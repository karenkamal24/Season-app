<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Services\ProfileService;
use App\Http\Resources\Auth\ProfileResource;
use App\Utils\ApiResponse;
use Illuminate\Support\Facades\Auth;
use App\Http\Requests\Auth\UpdateProfileRequest;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use App\Helpers\LangHelper;

class ProfileController extends Controller
{
    protected $profileService;

    public function __construct(ProfileService $profileService)
    {
        $this->profileService = $profileService;
    }

    public function show()
    {
        $user = Auth::user();

        return ApiResponse::send(
            Response::HTTP_OK,
            LangHelper::msg('profile_retrieved'),
            new ProfileResource($user)
        );
    }

    public function update(UpdateProfileRequest $request)
    {
        $user = $this->profileService->updateProfile($request);

        return ApiResponse::send(
            Response::HTTP_OK,
            LangHelper::msg('profile_updated'),
            new ProfileResource($user)
        );
    }

    public function updateFcmToken(Request $request)
    {
        // Laravel handles form method overrides before routing, but JSON requires an explicit check.
        abort_unless($request->isMethod('PUT') || $request->json('_method') === 'PUT', 405, '', ['Allow' => 'PUT']);

        $data = $request->validate(['fcm_token' => 'nullable|string']);
        $user = $request->user();

        if (array_key_exists('fcm_token', $data)) {
            $user->update($data);
        }

        return ApiResponse::send(
            Response::HTTP_OK,
            LangHelper::msg('profile_updated'),
            new ProfileResource($user)
        );
    }

    public function deleteAccount()
    {
        $user = Auth::user();
        
        if (!$user) {
            return ApiResponse::send(
                Response::HTTP_UNAUTHORIZED,
                LangHelper::msg('unauthorized'),
                null
            );
        }

        // Delete the user account
        $user->deleteAccount();

        return ApiResponse::send(
            Response::HTTP_OK,
            LangHelper::msg('account_deleted'),
            null
        );
    }
}
