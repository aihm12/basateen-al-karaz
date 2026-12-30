<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\DeliveryZone;
use App\Services\RiyadhDelivery;
use App\Models\Product;
use App\Models\User;
use App\Rules\GoogleMapsUrl;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AccountController extends Controller
{
    public function addresses(Request $r)
    {
        return response()->json(['data' => $r->user()->addresses()->get()]);
    }

    public function location(Request $r)
    {
        $d = $r->validate(['branch_id' => 'required|integer', 'latitude' => 'required|numeric|between:-90,90', 'longitude' => 'required|numeric|between:-180,180']);
        $branch = Branch::where('is_active', true)->findOrFail($d['branch_id']);

        return response()->json(['data' => RiyadhDelivery::locate($branch, $d['latitude'], $d['longitude'])]);
    }

    public function addAddress(Request $r)
    {
        $d = $r->validate(['maps_url' => ['nullable', 'string', 'max:2048', new GoogleMapsUrl], 'label' => 'required|string|max:80', 'district' => 'required_without:branch_id|string|max:120', 'street' => 'required|string|max:200', 'branch_id' => 'sometimes|integer', 'delivery_zone_id' => 'required_without:branch_id|integer|exists:delivery_zones,id', 'latitude' => 'required_with:longitude|nullable|numeric|between:-90,90', 'longitude' => 'required_with:latitude|nullable|numeric|between:-180,180', 'building_number' => 'nullable|string|max:40', 'floor' => 'nullable|string|max:20', 'apartment' => 'nullable|string|max:20', 'instructions' => 'nullable|string|max:1000', 'is_default' => 'sometimes|boolean']);
        if (isset($d['branch_id'])) {
            $branch = Branch::where('is_active', true)->findOrFail($d['branch_id']);
            $point = RiyadhDelivery::locate($branch, $d['latitude'] ?? null, $d['longitude'] ?? null);
            $d['district'] = $point['district'];
            unset($d['branch_id'], $d['delivery_zone_id'], $d['maps_url']);
        } else {
            $zone = DeliveryZone::where('is_active', true)->findOrFail($d['delivery_zone_id']);
            if ($zone->branch->delivery_pricing) {
                $point = RiyadhDelivery::locate($zone->branch, $d['latitude'] ?? null, $d['longitude'] ?? null);
                $d['district'] = $point['district'];
                unset($d['delivery_zone_id'], $d['maps_url']);
            } else {
                abort_unless(in_array($d['district'], $zone->districts ?? [], true), 422, 'District is outside the selected zone');
            }
        }
        $address = DB::transaction(function () use ($r, $d) {
            User::whereKey($r->user()->id)->lockForUpdate()->firstOrFail();
            if ($d['is_default'] ?? false) {
                $r->user()->addresses()->update(['is_default' => false]);
            }

            return $r->user()->addresses()->create($d);
        });

        return response()->json(['data' => $address], 201);
    }

    public function favorites(Request $r)
    {
        return response()->json(['data' => $r->user()->favorites()->where('is_active', true)->get()]);
    }

    public function favorite(Request $r, int $id)
    {
        Product::where('is_active', true)->findOrFail($id);
        $r->user()->favorites()->syncWithoutDetaching([$id]);

        return response()->noContent();
    }

    public function unfavorite(Request $r, int $id)
    {
        $r->user()->favorites()->detach($id);

        return response()->noContent();
    }
}
