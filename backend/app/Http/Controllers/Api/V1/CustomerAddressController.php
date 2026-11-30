<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Identity\Application\SaveCustomerAddress;
use App\Domain\Identity\Infrastructure\Persistence\Eloquent\CustomerAddress;
use App\Http\Controllers\Controller;
use App\Http\Requests\Identity\StoreCustomerAddressRequest;
use App\Http\Requests\Identity\UpdateCustomerAddressRequest;
use App\Http\Resources\CustomerAddressResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class CustomerAddressController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $addresses = $request->user()
            ->addresses()
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->get();

        return CustomerAddressResource::collection($addresses);
    }

    public function store(
        StoreCustomerAddressRequest $request,
        SaveCustomerAddress $action,
    ): JsonResponse {
        $address = $action->create($request->user(), $request->validated());

        return (new CustomerAddressResource($address))
            ->response()
            ->setStatusCode(201);
    }

    public function update(
        UpdateCustomerAddressRequest $request,
        SaveCustomerAddress $action,
        CustomerAddress $address,
    ): CustomerAddressResource {
        Gate::authorize('update', $address);

        $address = $action->update($request->user(), $address, $request->validated());

        return new CustomerAddressResource($address);
    }
}
