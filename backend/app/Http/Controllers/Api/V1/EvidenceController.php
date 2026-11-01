<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ConcernEvidence;
use App\Services\EvidenceStorage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streams private evidence files after a policy check. `?size=thumb` returns
 * the small preview used by lists and galleries, under the same check.
 */
class EvidenceController extends Controller
{
    public function show(Request $request, ConcernEvidence $evidence, EvidenceStorage $storage): StreamedResponse
    {
        // Respond 404 rather than 403 so other tenants cannot probe for files.
        abort_unless(Gate::allows('view', $evidence), 404);

        return $request->query('size') === 'thumb'
            ? $storage->thumbnailResponse($evidence)
            : $storage->response($evidence);
    }
}
