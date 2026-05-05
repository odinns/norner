<?php

declare(strict_types=1);

namespace App\Services\Norner;

use App\Data\Shared\WriteProvenanceLinkData;
use App\Models\ProvenanceLink;

class ProvenanceWriter
{
    public function link(WriteProvenanceLinkData $data): ProvenanceLink
    {
        $dedupeKey = hash('sha256', implode('|', [
            (string) $data->runId,
            $data->outputTarget,
            $data->claimKey,
            $data->evidenceType,
            $data->evidenceRef,
        ]));

        $link = ProvenanceLink::query()->firstOrCreate(
            [
                'run_id' => $data->runId,
                'dedupe_key' => $dedupeKey,
            ],
            [
                'output_target' => $data->outputTarget,
                'claim_key' => $data->claimKey,
                'evidence_type' => $data->evidenceType,
                'evidence_ref' => $data->evidenceRef,
                'metadata' => $data->metadata,
            ],
        );

        $link->refresh();

        return $link;
    }
}
