<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Identity\Application\RequestOtp;
use App\Domain\Identity\Application\VerifyOtp;
use App\Http\Controllers\Controller;
use App\Http\Requests\Identity\RequestOtpRequest;
use App\Http\Requests\Identity\VerifyOtpRequest;
use App\Http\Resources\UserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

class AuthController extends Controller
{
    public function requestOtp(RequestOtpRequest $request, RequestOtp $action): JsonResponse
    {
        $action->handle($request->string('email')->toString(), $request->ip());

        return response()->json([
            'message' => 'If the email is valid, a login code has been sent.',
        ], 202);
    }

    public function verifyOtp(VerifyOtpRequest $request, VerifyOtp $action): JsonResponse
    {
        if (! $request->hasSession()) {
            return response()->json([
                'message' => 'A stateful session is required.',
            ], 400);
        }

        $user = $action->handle(
            $request->string('email')->toString(),
            $request->string('code')->toString(),
            $request->input('name'),
            $request->input('phone'),
        );

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return (new UserResource($user->fresh()->load('roles')))
            ->response()
            ->setStatusCode(200);
    }

    public function logout(Request $request): Response
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }

    public function me(Request $request): JsonResponse
    {
        return (new UserResource($request->user()->load('roles')))
            ->response()
            ->setStatusCode(200);
    }
}
