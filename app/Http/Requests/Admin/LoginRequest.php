<?php

namespace App\Http\Requests\Admin;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'remember' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $credentials = [
            'email' => $this->string('email')->lower()->trim()->toString(),
            'password' => $this->string('password')->toString(),
        ];

        $user = User::query()->where('email', $credentials['email'])->first();

        if ($user !== null && ! $user->is_active) {
            throw ValidationException::withMessages([
                'email' => 'Your staff account has been deactivated.',
            ]);
        }

        if (! Auth::attempt($credentials, $this->boolean('remember'))) {
            throw ValidationException::withMessages([
                'email' => __('auth.failed'),
            ]);
        }

        /** @var User|null $authenticated */
        $authenticated = Auth::user();

        if ($authenticated === null || ! $authenticated->canAccessAdminPortal()) {
            Auth::logout();

            throw ValidationException::withMessages([
                'email' => 'You do not have permission to access the admin portal.',
            ]);
        }
    }
}
