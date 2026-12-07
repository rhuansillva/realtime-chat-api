<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Services\AuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AuthController extends Controller
{
    public function __construct(private readonly AuthService $auth) {}

    public function register(RegisterRequest $request): JsonResponse
    {
        $result = $this->auth->register(
            $request->string('name')->toString(),
            $request->string('email')->lower()->toString(),
            $request->string('password')->toString(),
            $request->string('device_name', 'api')->toString(),
        );

        return $this->tokenResponse($result, Response::HTTP_CREATED);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $result = $this->auth->login(
            $request->string('email')->lower()->toString(),
            $request->string('password')->toString(),
            $request->string('device_name', 'api')->toString(),
        );

        return $this->tokenResponse($result, Response::HTTP_OK);
    }

    public function logout(Request $request): Response
    {
        $this->auth->logout($request->user());

        return response()->noContent();
    }

    public function me(Request $request): UserResource
    {
        return new UserResource($request->user());
    }

    private function tokenResponse(array $result, int $status): JsonResponse
    {
        return response()->json([
            'token' => $result['token'],
            'token_type' => 'Bearer',
            'user' => [
                ...(new UserResource($result['user']))->resolve(),
                'email' => $result['user']->email,
            ],
        ], $status);
    }
}
