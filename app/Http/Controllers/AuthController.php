<?php

namespace App\Http\Controllers;

use App\Mail\OtpMail;
use App\Models\InfoUnlock;
use App\Models\User;
use App\Support\CartManager;
use App\Support\UnlockTokenManager;
use App\Support\WishlistManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    public function showLogin(): Response
    {
        return response()
            ->view('auth.login')
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache');
    }

    public function login(Request $request): RedirectResponse
    {
        // Accept either 'login' (email or mobile) or 'email'
        $loginInput = trim((string) ($request->input('login') ?? $request->input('email') ?? ''));
        $request->merge(['login_identifier' => $loginInput]);

        $data = $request->validate([
            'login_identifier' => ['required', 'string', 'max:150'],
            'password' => ['required', 'string'],
        ], [
            'login_identifier.required' => 'Please enter your Email or Mobile Number.',
        ]);

        $throttleKey = 'login:' . strtolower($data['login_identifier']) . '|' . $request->ip();
        if (RateLimiter::tooManyAttempts($throttleKey, 8)) {
            $seconds = RateLimiter::availableIn($throttleKey);
            return back()->withErrors([
                'login' => "Too many login attempts. Please try again in {$seconds} seconds.",
            ])->onlyInput('login', 'email');
        }

        // Check if user exists by email or mobile phone
        $user = User::where('email', $data['login_identifier'])
            ->orWhere('phone', $data['login_identifier'])
            ->first();

        if (!$user) {
            RateLimiter::hit($throttleKey, 60);
            return redirect()
                ->route('register')
                ->with('error', 'Account not found in our database. Please register as a new user.');
        }

        if (!$user->is_active || ($user->role === 'seller' && $user->seller_status !== 'approved' && $user->seller_status !== null)) {
            RateLimiter::hit($throttleKey, 60);
            $msg = match ($user->seller_status) {
                'pending' => 'Your seller account request is pending Super Admin approval. You will receive an email confirmation once approved.',
                'rejected' => 'Your seller account request was rejected by Super Admin.',
                default => 'Your account is currently disabled. Please contact admin.',
            };

            return back()->withErrors([
                'login' => $msg,
            ])->onlyInput('login', 'email');
        }

        if (!Hash::check($data['password'], $user->password)) {
            RateLimiter::hit($throttleKey, 60);
            return back()->withErrors([
                'login' => 'Invalid password. Please check and try again.',
            ])->onlyInput('login', 'email');
        }

        // If consumer hasn't verified email OTP yet, send a fresh 3-minute OTP
        if ($user->role === 'consumer' && is_null($user->email_verified_at)) {
            $this->issueAndSendOtp($user, 'register');
            $request->session()->put('pending_otp_user_id', $user->id);

            return redirect()
                ->route('otp.show')
                ->with('success', 'Please verify the 6-digit OTP sent to your email (valid for 3 minutes).');
        }

        RateLimiter::clear($throttleKey);
        $guestToken = UnlockTokenManager::currentToken($request);

        Auth::login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        $this->mergeGuestActivity($request, $user, $guestToken);

        $redirectTo = match ($user->role) {
            'admin' => route('admin.dashboard'),
            'seller' => route('seller.dashboard'),
            default => route('home'),
        };

        return redirect()->intended($redirectTo)->with('success', 'Welcome back, ' . $user->name . '!');
    }

    public function showRegister(): Response
    {
        return response()
            ->view('auth.register')
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache');
    }

    public function showSellerRegister(): Response
    {
        return response()
            ->view('auth.seller-register')
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache');
    }

    public function registerSeller(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'company_name' => ['required', 'string', 'max:150'],
            'gst_number' => ['required', 'string', 'min:10', 'max:20'],
            'phone' => ['required', 'string', 'min:8', 'max:25', 'unique:users,phone'],
            'city' => ['required', 'string', 'max:100'],
            'district' => ['required', 'string', 'max:100'],
            'pincode' => ['required', 'string', 'max:15'],
            'address' => ['required', 'string', 'max:500'],
            'email' => ['required', 'string', 'email', 'max:150', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        User::create([
            'name' => $data['name'],
            'company_name' => $data['company_name'],
            'gst_number' => strtoupper(trim($data['gst_number'])),
            'phone' => $data['phone'],
            'city' => $data['city'],
            'district' => $data['district'],
            'pincode' => $data['pincode'],
            'address' => $data['address'],
            'email' => $data['email'],
            'role' => 'seller',
            'seller_status' => 'pending',
            'password' => Hash::make($data['password']),
            'is_active' => false, // Blocked from login until Super Admin approves
            'email_verified_at' => now(),
        ]);

        return redirect()
            ->route('login')
            ->with('success', 'Your seller request has been sent to Super Admin! You can login once Admin accepts your request and sends confirmation.');
    }

    public function register(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:150', 'unique:users,email'],
            'phone' => ['required', 'string', 'min:8', 'max:25', 'unique:users,phone'],
            'gender' => ['required', 'in:male,female,other'],
            'city' => ['required', 'string', 'max:100'],
            'address' => ['required', 'string', 'min:5', 'max:300'],
            'pincode' => ['required', 'string', 'min:4', 'max:15'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'],
            'gender' => $data['gender'],
            'city' => $data['city'],
            'address' => $data['address'],
            'pincode' => $data['pincode'],
            'role' => 'consumer', // Public registration is strictly for Users; Sellers are created only by Super Admin
            'password' => Hash::make($data['password']),
            'is_active' => true,
            'email_verified_at' => null,
        ]);

        $this->issueAndSendOtp($user, 'register');
        $request->session()->put('pending_otp_user_id', $user->id);

        return redirect()
            ->route('otp.show')
            ->with('success', 'OTP sent to ' . $user->email . '. Please verify within 3 minutes.');
    }

    public function showOtpForm(Request $request): Response|RedirectResponse
    {
        $userId = $request->session()->get('pending_otp_user_id');
        if (!$userId || !($user = User::find($userId))) {
            return redirect()->route('login')->with('error', 'No pending verification found. Please log in or register.');
        }

        return response()
            ->view('auth.verify-otp', compact('user'))
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }

    public function verifyOtp(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'otp' => ['required', 'digits:6'],
        ]);

        $userId = $request->session()->get('pending_otp_user_id');
        $user = $userId ? User::find($userId) : null;

        if (!$user || !$user->otp_code || !$user->otp_expires_at) {
            return redirect()->route('login')->with('error', 'OTP session expired. Please log in again.');
        }

        if ($user->otp_expires_at->isPast()) {
            return back()->withErrors(['otp' => 'OTP expired (3-minute limit). Please click Resend OTP.']);
        }

        if (!Hash::check($data['otp'], $user->otp_code)) {
            return back()->withErrors(['otp' => 'Invalid OTP code. Please check your email and try again.']);
        }

        $guestToken = UnlockTokenManager::currentToken($request);

        $user->update([
            'email_verified_at' => now(),
            'otp_code' => null,
            'otp_expires_at' => null,
            'otp_purpose' => null,
        ]);

        $request->session()->forget('pending_otp_user_id');
        Auth::login($user);
        $request->session()->regenerate();

        $this->mergeGuestActivity($request, $user, $guestToken);

        return redirect()->route('home')->with('success', 'Email verified! Welcome to VardanShop, ' . $user->name . '!');
    }

    public function resendOtp(Request $request): RedirectResponse
    {
        $userId = $request->session()->get('pending_otp_user_id');
        $user = $userId ? User::find($userId) : null;

        if (!$user) {
            return redirect()->route('login');
        }

        $this->issueAndSendOtp($user, 'register');

        return back()->with('success', 'A new 6-digit OTP has been sent to ' . $user->email . ' (valid for 3 minutes).');
    }

    public function showForgotPassword(): Response
    {
        return response()
            ->view('auth.forgot-password')
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }

    public function sendResetOtp(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
        ]);

        $user = User::where('email', $data['email'])->first();
        if (!$user) {
            return back()->withErrors(['email' => 'No account found with this email address.']);
        }

        $this->issueAndSendOtp($user, 'reset_password');
        $request->session()->put('reset_otp_user_id', $user->id);

        return redirect()
            ->route('password.reset.form')
            ->with('success', 'Password reset OTP sent to ' . $user->email . ' (valid for 3 minutes).');
    }

    public function showResetPassword(Request $request): Response|RedirectResponse
    {
        $userId = $request->session()->get('reset_otp_user_id');
        if (!$userId || !($user = User::find($userId))) {
            return redirect()->route('password.forgot')->with('error', 'Please enter your email first.');
        }

        return response()
            ->view('auth.reset-password', compact('user'))
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }

    public function resetPassword(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'otp' => ['required', 'digits:6'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        $userId = $request->session()->get('reset_otp_user_id');
        $user = $userId ? User::find($userId) : null;

        if (!$user || !$user->otp_code || !$user->otp_expires_at || $user->otp_purpose !== 'reset_password') {
            return redirect()->route('password.forgot')->with('error', 'Reset session expired. Please request a new OTP.');
        }

        if ($user->otp_expires_at->isPast()) {
            return back()->withErrors(['otp' => 'OTP expired (3 minutes limit). Please request a new OTP.']);
        }

        if (!Hash::check($data['otp'], $user->otp_code)) {
            return back()->withErrors(['otp' => 'Incorrect OTP. Please try again.']);
        }

        $user->update([
            'password' => Hash::make($data['password']),
            'otp_code' => null,
            'otp_expires_at' => null,
            'otp_purpose' => null,
            'email_verified_at' => $user->email_verified_at ?: now(),
        ]);

        $request->session()->forget('reset_otp_user_id');

        return redirect()->route('login')->with('success', 'Password updated successfully! Please log in with your new password.');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')->with('success', 'Logged out safely.');
    }

    private function issueAndSendOtp(User $user, string $purpose): string
    {
        $otp = (string) random_int(100000, 999999);

        $user->update([
            'otp_code' => Hash::make($otp),
            'otp_expires_at' => now()->addMinutes(3),
            'otp_purpose' => $purpose,
        ]);

        try {
            Mail::to($user->email)->send(new OtpMail($user->name, $otp, $purpose));
        } catch (\Throwable $e) {
            Log::warning('Failed to send OTP email', [
                'email' => $user->email,
                'error' => $e->getMessage(),
            ]);
        }

        return $otp;
    }

    private function mergeGuestActivity(Request $request, User $user, ?string $guestToken): void
    {
        WishlistManager::mergeGuestIntoUser($request, $user);
        CartManager::mergeGuestIntoUser($request, $user);

        if ($guestToken) {
            $hash = UnlockTokenManager::hashToken($guestToken);
            InfoUnlock::whereNull('user_id')
                ->where('guest_token_hash', $hash)
                ->update(['user_id' => $user->id]);
        }
    }
}
