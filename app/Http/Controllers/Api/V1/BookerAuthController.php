<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Distributor;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class BookerAuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'login' => ['required', 'string'],
            'password' => ['required', 'string'],
            'device_id' => ['nullable', 'string', 'max:128'],
        ]);

        $login = trim($data['login']);

        $user = User::where(function ($q) use ($login) {
            $q->where('email', $login)
                ->orWhere('name', $login);
        })->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid credentials.',
            ], 401);
        }

        // Single-device binding enforcement (FRD AP-01)
        $deviceId = isset($data['device_id']) ? trim($data['device_id']) : null;
        if ($deviceId) {
            if (empty($user->registered_device_id)) {
                $user->registered_device_id = $deviceId;
                $user->device_reset_requested = false;
                $user->save();
            } elseif ($user->registered_device_id !== $deviceId) {
                $user->device_reset_requested = true;
                $user->save();
                return response()->json([
                    'success' => false,
                    'message' => 'This account is registered on another device. Contact your admin to approve a device change.',
                ], 403);
            }
        }

        $distributor = $this->resolveDistributor($user);
        if (! $distributor) {
            return response()->json([
                'success' => false,
                'message' => 'No active distributor account is linked to this user.',
            ], 403);
        }

        $token = $user->createToken('order-booker-mobile')->plainTextToken;

        return response()->json([
            'success' => true,
            'token' => $token,
            'user' => $this->formatUser($user, $distributor),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        $distributor = $this->resolveDistributor($user);

        if (! $distributor) {
            return response()->json([
                'success' => false,
                'message' => 'No active distributor linked to this account.',
            ], 403);
        }

        return response()->json([
            'success' => true,
            'user' => $this->formatUser($user, $distributor),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json([
            'success' => true,
            'message' => 'Logged out successfully.',
        ]);
    }

    public static function resolveDistributor(User $user): ?Distributor
    {
        if ($user->usertype === 'order_booker') {
            if (! $user->distributor_id) {
                return null;
            }
            return Distributor::where('id', $user->distributor_id)
                ->where('status', 'active')
                ->first();
        }

        // Allow distributor owner account to test/use the mobile app too
        $owned = Distributor::where('user_id', $user->id)
            ->where('status', 'active')
            ->first();
        if ($owned) {
            return $owned;
        }

        if ($user->distributor_id) {
            return Distributor::where('id', $user->distributor_id)
                ->where('status', 'active')
                ->first();
        }

        return null;
    }

    private function formatUser(User $user, Distributor $distributor): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'usertype' => $user->usertype ?? 'user',
            'distributor' => [
                'id' => $distributor->id,
                'name' => $distributor->name,
                'code' => $distributor->code,
                'city' => $distributor->city,
                'area' => $distributor->area,
                'phone' => $distributor->phone,
            ],
        ];
    }
}
