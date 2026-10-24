<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ConcernEvidence;
use App\Services\EvidenceStorage;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streams private evidence files after a policy check.
 */
class EvidenceController extends Controller
{
    public function show(ConcernEvidence $evidence, EvidenceStorage $storage): StreamedResponse
    {
        // Respond 404 rather than 403 so other tenants cannot probe for files.
        abort_unless(Gate::allows('view', $evidence), 404);

        return $storage->response($evidence);
    }
}
