<?php

declare(strict_types=1);

namespace App\Actions\Identity;

use App\Models\AppleMessagesParticipant;
use App\Models\ContactAlias;
use App\Models\ContactPerson;
use App\Models\FacebookPerson;
use App\Models\GmailAccount;
use App\Models\GmailMessage;
use App\Models\IdentityMergeCandidate;
use App\Models\IdentitySourceIdentity;
use App\Models\LinkedinPerson;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class DiscoverPeopleAction
{
    /**
     * @return array{source_identities:int, merge_candidates:int}
     */
    public function __invoke(): array
    {
        $this->discoverFacebookPeople();
        $this->discoverAppleMessagesParticipants();
        $this->discoverGmailHeaderPeople();
        $this->discoverLinkedinPeople();
        $this->discoverContactPeopleWithCommunicationEvidence();
        $this->discoverMergeCandidates();

        return [
            'source_identities' => IdentitySourceIdentity::query()->count(),
            'merge_candidates' => IdentityMergeCandidate::query()->count(),
        ];
    }

    private function discoverFacebookPeople(): void
    {
        FacebookPerson::query()
            ->withCount(['socialEdges'])
            ->withCount([
                'messagesSent',
                'threadParticipations',
                'reactions',
                'messageReactions',
            ])
            ->get()
            ->each(function (FacebookPerson $person): void {
                $counts = [
                    'messages' => $person->messages_sent_count,
                    'threads' => $person->thread_participations_count,
                    'reactions' => $person->reactions_count + $person->message_reactions_count,
                    'social_edges' => $person->social_edges_count,
                ];

                if (array_sum($counts) === 0) {
                    return;
                }

                $this->sourceIdentity(
                    sourceType: 'facebook',
                    sourceTable: 'facebook_people',
                    sourceRecordId: (string) $person->id,
                    displayLabel: $person->display_name,
                    metadata: ['evidence_counts' => $counts],
                );
            });
    }

    private function discoverAppleMessagesParticipants(): void
    {
        AppleMessagesParticipant::query()
            ->withCount('sentMessages')
            ->get()
            ->each(function (AppleMessagesParticipant $participant): void {
                if ($participant->sent_messages_count === 0) {
                    return;
                }

                $label = $participant->display_name ?: $participant->uncanonicalized_identifier ?: $participant->identifier;

                $this->sourceIdentity(
                    sourceType: 'apple_messages',
                    sourceTable: 'apple_messages_participants',
                    sourceRecordId: (string) $participant->id,
                    displayLabel: $label,
                    metadata: [
                        'identifier' => $participant->identifier,
                        'normalized_phone' => $this->normalizePhoneIdentifier($participant->identifier),
                        'message_count' => $participant->sent_messages_count,
                    ],
                );
            });
    }

    private function discoverGmailHeaderPeople(): void
    {
        $accountEmails = GmailAccount::query()
            ->pluck('account_email')
            ->filter()
            ->map(fn (string $email): string => strtolower($email))
            ->unique()
            ->values()
            ->all();

        /** @var array<string, array{email:string, label:string, count:int}> $people */
        $people = [];

        GmailMessage::query()
            ->get(['from_header', 'to_header', 'cc_header'])
            ->each(function (GmailMessage $message) use (&$people, $accountEmails): void {
                foreach ([$message->from_header, $message->to_header, $message->cc_header] as $header) {
                    foreach ($this->parseMailboxes($header) as $mailbox) {
                        if (in_array($mailbox['email'], $accountEmails, true)) {
                            continue;
                        }

                        $email = $mailbox['email'];
                        $people[$email] ??= [
                            'email' => $email,
                            'label' => $mailbox['name'] ?: $email,
                            'count' => 0,
                        ];
                        $people[$email]['count']++;
                    }
                }
            });

        foreach ($people as $person) {
            $this->sourceIdentity(
                sourceType: 'gmail',
                sourceTable: 'gmail_messages',
                sourceRecordId: 'email:'.$person['email'],
                displayLabel: $person['label'],
                metadata: [
                    'email' => $person['email'],
                    'message_count' => $person['count'],
                ],
            );
        }
    }

    private function discoverLinkedinPeople(): void
    {
        LinkedinPerson::query()
            ->withCount([
                'connections',
                'sentInvitations',
                'receivedInvitations',
                'recommendations',
                'endorsements',
                'messagesSent',
            ])
            ->get()
            ->each(function (LinkedinPerson $person): void {
                $counts = [
                    'connections' => $person->connections_count,
                    'invitations' => $person->sent_invitations_count + $person->received_invitations_count,
                    'recommendations' => $person->recommendations_count,
                    'endorsements' => $person->endorsements_count,
                    'messages' => $person->messages_sent_count,
                ];

                if (array_sum($counts) === 0) {
                    return;
                }

                $this->sourceIdentity(
                    sourceType: 'linkedin',
                    sourceTable: 'linkedin_people',
                    sourceRecordId: (string) $person->id,
                    displayLabel: $person->display_name,
                    metadata: [
                        'profile_url' => $person->profile_url,
                        'evidence_counts' => $counts,
                    ],
                );
            });
    }

    private function discoverContactPeopleWithCommunicationEvidence(): void
    {
        $keys = $this->communicationMatchKeys();

        ContactPerson::query()
            ->with('aliases')
            ->get()
            ->each(function (ContactPerson $person) use ($keys): void {
                $matchingAliases = $person->aliases
                    ->filter(fn (ContactAlias $alias): bool => in_array($this->aliasMatchKey($alias), $keys, true));

                if ($matchingAliases->isEmpty()) {
                    return;
                }

                $this->sourceIdentity(
                    sourceType: 'contacts',
                    sourceTable: 'contact_people',
                    sourceRecordId: (string) $person->id,
                    displayLabel: $person->display_name,
                    metadata: [
                        'matched_aliases' => $matchingAliases
                            ->map(fn (ContactAlias $alias): array => [
                                'type' => $alias->alias_type,
                                'value' => $alias->value,
                                'normalized_value' => $alias->normalized_value,
                            ])
                            ->values()
                            ->all(),
                    ],
                );
            });
    }

    private function discoverMergeCandidates(): void
    {
        $groups = [];

        IdentitySourceIdentity::query()
            ->get()
            ->each(function (IdentitySourceIdentity $identity) use (&$groups): void {
                foreach ($this->sourceIdentityMatchKeys($identity) as $key => $confidence) {
                    $groups[$key]['confidence'] = $this->strongestConfidence($groups[$key]['confidence'] ?? 'low', $confidence);
                    $groups[$key]['identities'][] = $identity;
                }
            });

        foreach ($groups as $key => $group) {
            $identities = collect($group['identities'])
                ->unique('source_ref')
                ->values();

            if ($identities->count() < 2) {
                continue;
            }

            $this->mergeCandidate(
                key: $key,
                identities: $identities,
                confidence: $group['confidence'],
            );
        }
    }

    /**
     * @param  Collection<int, IdentitySourceIdentity>  $identities
     */
    private function mergeCandidate(string $key, Collection $identities, string $confidence): void
    {
        $refs = $identities
            ->pluck('source_ref')
            ->sort()
            ->values()
            ->all();
        $candidateKey = hash('xxh128', implode('|', $refs).'|'.$key);
        $candidate = IdentityMergeCandidate::query()->firstOrNew(['candidate_key' => $candidateKey]);

        if ($candidate->exists && $candidate->status !== 'pending') {
            return;
        }

        $candidate->fill([
            'proposed_person_label' => $this->proposedPersonLabel($identities),
            'source_identity_refs' => $refs,
            'reason' => Str::before($key, ':'),
            'confidence' => $confidence,
            'evidence_summary' => [
                'match_key' => $key,
                'sources' => $identities
                    ->map(fn (IdentitySourceIdentity $identity): array => [
                        'source_type' => $identity->source_type,
                        'source_ref' => $identity->source_ref,
                        'display_label' => $identity->display_label,
                    ])
                    ->values()
                    ->all(),
            ],
            'status' => 'pending',
        ])->save();
    }

    /**
     * @param  Collection<int, IdentitySourceIdentity>  $identities
     */
    private function proposedPersonLabel(Collection $identities): string
    {
        $identity = $identities
            ->sortByDesc(fn (IdentitySourceIdentity $identity): int => mb_strlen($identity->display_label))
            ->first();

        if (! $identity instanceof IdentitySourceIdentity) {
            return 'Unknown Person';
        }

        return $identity->display_label;
    }

    /**
     * @return array<string, string>
     */
    private function sourceIdentityMatchKeys(IdentitySourceIdentity $identity): array
    {
        $keys = [];

        $metadata = $identity->source_metadata ?? [];
        $email = $metadata['email'] ?? null;
        $phone = $metadata['normalized_phone'] ?? null;
        $profileUrl = $metadata['profile_url'] ?? null;

        if (is_string($email) && $email !== '') {
            $keys['exact-email:'.strtolower($email)] = 'high';
        }

        if (is_string($phone) && $phone !== '') {
            $keys['exact-phone:'.$phone] = 'high';
        }

        if (is_string($profileUrl) && $profileUrl !== '') {
            $keys['exact-profile-url:'.$this->normalized($profileUrl)] = 'high';
        }

        foreach (($metadata['matched_aliases'] ?? []) as $alias) {
            if (! is_array($alias)) {
                continue;
            }

            $type = $alias['type'] ?? null;
            $value = $alias['normalized_value'] ?? null;

            if ($type === 'email' && is_string($value)) {
                $keys['exact-email:'.strtolower($value)] = 'high';
            }

            if ($type === 'phone' && is_string($value)) {
                $keys['exact-phone:'.$this->normalizePhoneIdentifier($value)] = 'high';
            }
        }

        if ($identity->normalized_label !== '') {
            $keys['display-name:'.$identity->normalized_label] = 'low';
        }

        return $keys;
    }

    /**
     * @return list<string>
     */
    private function communicationMatchKeys(): array
    {
        $keys = IdentitySourceIdentity::query()
            ->where('source_type', '!=', 'contacts')
            ->get()
            ->flatMap(function (IdentitySourceIdentity $identity): array {
                $metadata = $identity->source_metadata ?? [];
                $keys = [];

                if (is_string($metadata['email'] ?? null)) {
                    $keys[] = 'email:'.strtolower($metadata['email']);
                }

                if (is_string($metadata['normalized_phone'] ?? null)) {
                    $keys[] = 'phone:'.$metadata['normalized_phone'];
                }

                return $keys;
            })
            ->unique()
            ->values()
            ->all();

        /** @var list<string> $keys */
        return $keys;
    }

    private function aliasMatchKey(ContactAlias $alias): string
    {
        if ($alias->alias_type === 'phone') {
            return 'phone:'.$this->normalizePhoneIdentifier($alias->normalized_value);
        }

        if ($alias->alias_type === 'email') {
            return 'email:'.strtolower($alias->normalized_value);
        }

        return $alias->alias_type.':'.$this->normalized($alias->normalized_value);
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function sourceIdentity(
        string $sourceType,
        string $sourceTable,
        string $sourceRecordId,
        string $displayLabel,
        array $metadata,
    ): IdentitySourceIdentity {
        return IdentitySourceIdentity::query()->updateOrCreate(
            [
                'source_type' => $sourceType,
                'source_table' => $sourceTable,
                'source_record_id' => $sourceRecordId,
            ],
            [
                'source_ref' => $sourceTable.':'.$sourceRecordId,
                'display_label' => $displayLabel,
                'normalized_label' => $this->normalized($displayLabel),
                'source_metadata' => $metadata,
            ],
        );
    }

    /**
     * @return list<array{name:string, email:string}>
     */
    private function parseMailboxes(?string $header): array
    {
        if (! is_string($header) || trim($header) === '') {
            return [];
        }

        preg_match_all('/(?:"?([^"<,]*)"?\s*)?<([^<>\s]+@[^<>\s]+)>|([^<,\s]+@[^<,\s]+)/', $header, $matches, PREG_SET_ORDER);

        $mailboxes = [];

        foreach ($matches as $match) {
            $email = strtolower(trim(($match[2] ?? '') ?: ($match[3] ?? ''), " \t\n\r\0\x0B,;"));

            if ($email === '') {
                continue;
            }

            $mailboxes[] = [
                'name' => trim($match[1] ?? '', " \t\n\r\0\x0B\"'"),
                'email' => $email,
            ];
        }

        return $mailboxes;
    }

    private function strongestConfidence(string $current, string $candidate): string
    {
        $rank = ['low' => 1, 'medium' => 2, 'high' => 3];

        return ($rank[$candidate] ?? 0) > ($rank[$current] ?? 0) ? $candidate : $current;
    }

    private function normalizePhoneIdentifier(string $value): ?string
    {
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

    private function normalized(string $value): string
    {
        return (string) Str::of($value)
            ->lower()
            ->replaceMatches('/[<>"\']/', '')
            ->replaceMatches('/\s+/', ' ')
            ->trim();
    }
}
