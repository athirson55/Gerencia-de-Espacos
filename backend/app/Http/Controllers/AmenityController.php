<?php

namespace App\Http\Controllers;

use App\Http\Resources\AmenityResource;
use App\Models\Amenity;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AmenityController extends Controller
{
    /** GET /api/recursos: equipamentos que um espaço pode ter (Wi-Fi, Projetor...). */
    public function index(): AnonymousResourceCollection
    {
        return AmenityResource::collection(Amenity::query()->orderBy('name')->get());
    }
}
