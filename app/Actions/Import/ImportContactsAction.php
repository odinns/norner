<?php

declare(strict_types=1);

namespace App\Actions\Import;

use App\Actions\Import\Support\ImportRunExecutor;
use App\Data\Import\ContactsImportResultData;
use App\Data\Intake\ImporterDispatchData;
use App\Models\ContactAlias;
use App\Models\ContactPerson;
use App\Models\ContactSourceSet;
use App\Models\Run;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use PDO;
use PDOStatement;

/**
 * @phpstan-type ContactRecordRow array{source_record_id:mixed,first_name:mixed,last_name:mixed,organization:mixed}
 * @phpstan-type ContactPhoneRow array{source_record_id:mixed,owner_id:mixed,full_number:mixed}
 * @phpstan-type ContactEmailRow array{source_record_id:mixed,owner_id:mixed,address:mixed}
 */
class ImportContactsAction
{
    public function __construct(
        private readonly ImportRunExecutor $importRunExecutor,
    ) {}

    public function __invoke(ImporterDispatchData $dispatchPayload): ContactsImportResultData
    {
        $execution = $this->importRunExecutor->execute(
            dispatchPayload: $dispatchPayload,
            operation: 'contacts-import',
            import: fn (Run $run): array => $this->importDatabase($dispatchPayload),
            writeArtifacts: fn (Run $run, array $summary): null => null,
        );
        /** @var array{
         *     run:Run,
         *     summary:array{
         *         source_file:string,
         *         source_set_id:int,
         *         people:int,
         *         aliases:int,
         *         phone_aliases:int,
         *         email_aliases:int
         *     }
         * } $execution
         */

        return new ContactsImportResultData(
            run: $execution['run'],
            summary: $execution['summary'],
        );
    }

    /**
     * @return array{
     *     source_file:string,
     *     source_set_id:int,
     *     people:int,
     *     aliases:int,
     *     phone_aliases:int,
     *     email_aliases:int
     * }
     */
    private function importDatabase(ImporterDispatchData $dispatchPayload): array
    {
        $source = $this->resolveSourcePath($dispatchPayload->sourceLocator);
        $sqlite = $this->connectToAddressBookDatabase($source);

        $sourceSet = ContactSourceSet::query()->updateOrCreate(
            ['source_locator' => $source],
            [
                'source_key' => 'contacts:'.sha1($source),
                'access_mode' => $dispatchPayload->accessMode,
            ],
        );

        $peopleBySourceId = [];

        foreach ($this->loadContactRows($sqlite) as $row) {
            $sourceRecordId = (string) $row['source_record_id'];
            $displayName = $this->displayName($row['first_name'], $row['last_name'], $row['organization']);

            if ($displayName === null) {
                continue;
            }

            $person = ContactPerson::query()->updateOrCreate(
                [
                    'contact_source_set_id' => $sourceSet->id,
                    'source_record_id' => $sourceRecordId,
                ],
                [
                    'display_name' => $displayName,
                    'first_name' => $this->nullableString($row['first_name']),
                    'last_name' => $this->nullableString($row['last_name']),
                    'organization' => $this->nullableString($row['organization']),
                ],
            );

            $peopleBySourceId[$sourceRecordId] = $person;
            $this->upsertAlias($person, 'name', $displayName, $this->normalizedName($displayName), 'ZABCDRECORD', $sourceRecordId);
        }

        $phoneAliases = 0;

        foreach ($this->loadPhoneRows($sqlite) as $row) {
            $person = $peopleBySourceId[(string) $row['owner_id']] ?? null;
            $value = $this->nullableString($row['full_number']);
            $normalized = $this->normalizePhoneIdentifier($value);

            if ($person === null) {
                continue;
            }
            if ($value === null) {
                continue;
            }
            if ($normalized === null) {
                continue;
            }

            $this->upsertAlias($person, 'phone', $value, $normalized, 'ZABCDPHONENUMBER', (string) $row['source_record_id']);
            $phoneAliases++;
        }

        $emailAliases = 0;

        foreach ($this->loadEmailRows($sqlite) as $row) {
            $person = $peopleBySourceId[(string) $row['owner_id']] ?? null;
            $value = $this->nullableString($row['address']);
            $normalized = $this->normalizeEmailIdentifier($value);

            if ($person === null) {
                continue;
            }
            if ($value === null) {
                continue;
            }
            if ($normalized === null) {
                continue;
            }

            $this->upsertAlias($person, 'email', $value, $normalized, 'ZABCDEMAILADDRESS', (string) $row['source_record_id']);
            $emailAliases++;
        }

        return [
            'source_file' => $source,
            'source_set_id' => $sourceSet->id,
            'people' => count($peopleBySourceId),
            'aliases' => ContactAlias::query()
                ->whereIn('contact_person_id', collect($peopleBySourceId)->pluck('id')->all())
                ->count(),
            'phone_aliases' => $phoneAliases,
            'email_aliases' => $emailAliases,
        ];
    }

    private function resolveSourcePath(string $source): string
    {
        $resolved = realpath($source);
        $sourcePath = $resolved !== false ? $resolved : $source;

        if (! File::exists($sourcePath) || ! File::isFile($sourcePath)) {
            throw new InvalidArgumentException('Malformed Contacts source payload: AddressBook database is not reachable.');
        }

        return $sourcePath;
    }

    private function connectToAddressBookDatabase(string $databasePath): PDO
    {
        $sqlite = new PDO('sqlite:'.$databasePath);
        $sqlite->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $sqlite->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

        return $sqlite;
    }

    /**
     * @return list<ContactRecordRow>
     */
    private function loadContactRows(PDO $sqlite): array
    {
        if (! $this->hasAddressBookTables($sqlite, ['ZABCDRECORD'])) {
            return [];
        }

        return array_values($this->queryOrFail($sqlite, <<<'SQL'
            SELECT
                r.Z_PK AS source_record_id,
                r.ZFIRSTNAME AS first_name,
                r.ZLASTNAME AS last_name,
                r.ZORGANIZATION AS organization
            FROM ZABCDRECORD r
        SQL)->fetchAll());
    }

    /**
     * @return list<ContactPhoneRow>
     */
    private function loadPhoneRows(PDO $sqlite): array
    {
        if (! $this->hasAddressBookTables($sqlite, ['ZABCDPHONENUMBER'])) {
            return [];
        }

        return array_values($this->queryOrFail($sqlite, <<<'SQL'
            SELECT
                p.Z_PK AS source_record_id,
                p.ZOWNER AS owner_id,
                p.ZFULLNUMBER AS full_number
            FROM ZABCDPHONENUMBER p
            WHERE p.ZFULLNUMBER IS NOT NULL
        SQL)->fetchAll());
    }

    /**
     * @return list<ContactEmailRow>
     */
    private function loadEmailRows(PDO $sqlite): array
    {
        if (! $this->hasAddressBookTables($sqlite, ['ZABCDEMAILADDRESS'])) {
            return [];
        }

        return array_values($this->queryOrFail($sqlite, <<<'SQL'
            SELECT
                e.Z_PK AS source_record_id,
                e.ZOWNER AS owner_id,
                e.ZADDRESS AS address
            FROM ZABCDEMAILADDRESS e
            WHERE e.ZADDRESS IS NOT NULL
        SQL)->fetchAll());
    }

    /**
     * @param  list<string>  $tables
     */
    private function hasAddressBookTables(PDO $sqlite, array $tables): bool
    {
        $rows = $this->queryOrFail($sqlite, "SELECT name FROM sqlite_master WHERE type = 'table'")->fetchAll();

        $tableNames = array_map(static fn (array $row): string => (string) ($row['name'] ?? ''), $rows);

        return array_diff($tables, $tableNames) === [];
    }

    private function queryOrFail(PDO $sqlite, string $sql): PDOStatement
    {
        $statement = $sqlite->query($sql);

        if (! $statement instanceof PDOStatement) {
            throw new InvalidArgumentException('Malformed Contacts source payload: SQLite query failed.');
        }

        return $statement;
    }

    private function upsertAlias(ContactPerson $person, string $type, string $value, string $normalized, string $sourceTable, string $sourceRecordId): void
    {
        ContactAlias::query()->updateOrCreate(
            [
                'contact_person_id' => $person->id,
                'alias_type' => $type,
                'normalized_value' => $normalized,
            ],
            [
                'value' => $value,
                'source_table' => $sourceTable,
                'source_record_id' => $sourceRecordId,
            ],
        );
    }

    private function displayName(mixed $firstName, mixed $lastName, mixed $organization): ?string
    {
        $parts = array_values(array_filter([
            $this->nullableString($firstName),
            $this->nullableString($lastName),
        ]));

        if ($parts !== []) {
            return implode(' ', $parts);
        }

        return $this->nullableString($organization);
    }

    private function normalizePhoneIdentifier(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $value);

        if (! is_string($digits) || $digits === '') {
            return null;
        }

        if (str_starts_with($digits, '0045')) {
            $digits = substr($digits, 2);
        } elseif (strlen($digits) === 8) {
            $digits = '45'.$digits;
        }

        return $digits;
    }

    private function normalizeEmailIdentifier(mixed $value): ?string
    {
        $email = $this->nullableString($value);

        return $email === null ? null : strtolower($email);
    }

    private function normalizedName(string $value): string
    {
        return (string) str($value)
            ->lower()
            ->replaceMatches('/[<>"\']/', '')
            ->replaceMatches('/\s+/', ' ')
            ->trim();
    }

    private function nullableString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
