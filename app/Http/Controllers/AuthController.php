<?php

namespace App\Http\Controllers;

use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Models\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;

/**
 * @group Authentication
 *
 * Endpoints for registering new users and obtaining API access tokens.
 */
class AuthController extends Controller
{
    /**
     * Register a new user
     *
     * Creates a new user account and returns a Sanctum Bearer token.
     *
     * @unauthenticated
     *
     * @response 201 scenario="Success" {
     *   "message": "Successfully Registered",
     *   "user": {
     *     "id": 1,
     *     "name": "Ahmed",
     *     "email": "ahmed@example.com"
     *   },
     *   "token": "1|2xSLLexwJNix7nrsrmWNuPu3ODNRrOneZRZnFqGMbbd48540"
     * }
     * @response 422 scenario="Validation Error" {
     *   "message": "The email has already been taken.",
     *   "errors": {
     *     "email": [
     *       "The email has already been taken."
     *     ]
     *   }
     * }
     */
    public function register(RegisterRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $validated['password'] = Hash::make($validated['password']);
        $user = User::create($validated);
        $token = $user->createToken('api')->plainTextToken;

        return response()->json([
            'message' => 'Successfully Registered',
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
            ],
            'token' => $token,
        ], 201);
    }

    /**
     * Login user
     *
     * Authenticates an existing user and issues a new Sanctum Bearer token.
     *
     * @unauthenticated
     *
     * @response 200 scenario="Success" {
     *   "message": "Login Successful.",
     *   "user": {
     *     "id": 1,
     *     "name": "Ahmed",
     *     "email": "ahmed@example.com"
     *   },
     *   "token": "2|xYzAbCdEfGhIjKlMnOpQrStUvWx123456"
     * }
     * @response 401 scenario="Invalid Credentials" {
     *   "message": "Invalid email or password."
     * }
     * @response 422 scenario="Validation Error" {
     *   "message": "The email field is required.",
     *   "errors": {
     *     "email": [
     *       "The email field is required."
     *     ]
     *   }
     * }
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::where('email', $request->email)->first();
        if (! $user || ! Hash::check($request->password, $user->password)) {
            throw new AuthenticationException('Invalid email or password.');
        }

        $token = $user->createToken('api')->plainTextToken;

        return response()->json([
            'message' => 'Login Successful.',
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
            ],
            'token' => $token,
        ], 200);
    }
}
