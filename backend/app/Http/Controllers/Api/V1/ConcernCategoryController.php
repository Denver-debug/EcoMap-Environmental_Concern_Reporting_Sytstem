<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\V1\ConcernCategoryResource;
use App\Models\ConcernCategory;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * @group Directory
 *
 * @unauthenticated
 */
class ConcernCategoryController extends ApiController
{
    public function index(): AnonymousResourceCollection
    {
        return ConcernCategoryResource::collection(ConcernCategory::query()->active()->ordered()->get());
    }
}
