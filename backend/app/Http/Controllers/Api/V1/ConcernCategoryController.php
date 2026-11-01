<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\ConcernCategoryResource;
use App\Models\ConcernCategory;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ConcernCategoryController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return ConcernCategoryResource::collection(ConcernCategory::query()->active()->ordered()->get());
    }
}
