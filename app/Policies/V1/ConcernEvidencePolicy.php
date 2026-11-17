<?php

namespace App\Policies\V1;

use App\Enums\EvidencePurpose;
use App\Enums\ResponseVisibility;
use App\Models\ConcernEvidence;
use App\Models\User;
use App\Services\Jurisdiction;

class ConcernEvidencePolicy
{
    public function __construct(private readonly Jurisdiction $jurisdiction) {}

    /**
     * Personnel see all evidence of reports they handle. Reporters see their
     * own photos, resolution evidence, and photos attached to public responses.
     */
    public function view(User $user, ConcernEvidence $evidence): bool
    {
        $concern = $evidence->concern;

        if ($this->jurisdiction->isPersonnelFor($user, $concern)) {
            return true;
        }

        if ($concern->reporter_id !== $user->id) {
            return false;
        }

        return match ($evidence->purpose) {
            EvidencePurpose::Report, EvidencePurpose::Resolution => true,
            EvidencePurpose::Response => $evidence->response?->visibility === ResponseVisibility::Public,
        };
    }
}
