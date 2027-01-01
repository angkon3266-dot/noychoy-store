<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ShipToAddress;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The saved ship-to addresses on the purchase order form. Every action answers
 * with the whole list, so the form's dropdown is always what is stored.
 */
class ShipToAddressController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        return $this->saved(ShipToAddress::create($this->validated($request)));
    }

    public function update(Request $request, ShipToAddress $address): JsonResponse
    {
        $address->update($this->validated($request, $address));

        return $this->saved($address);
    }

    public function destroy(ShipToAddress $address): JsonResponse
    {
        $address->delete();

        return $this->saved();
    }

    protected function validated(Request $request, ?ShipToAddress $address = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('ship_to_addresses', 'name')->ignore($address?->getKey())],
            'address' => ['required', 'string', 'max:5000'],
        ], [
            'name.required' => 'Give the address a name.',
            'name.unique' => 'Another saved address already has this name.',
            'address.required' => 'Write the address first.',
        ]);
    }

    protected function saved(?ShipToAddress $address = null): JsonResponse
    {
        return response()->json(['ok' => true, 'id' => $address?->id, 'addresses' => ShipToAddress::forForm()]);
    }
}
