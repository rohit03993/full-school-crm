<?php

namespace App\Http\Controllers\StudentPortal;

use App\Http\Controllers\Controller;
use App\Http\Controllers\StudentPortal\Concerns\ResolvesPortalStudent;
use App\Models\Student;
use App\Services\StudentAuthService;
use App\Services\WhatsAppOtpService;
use App\Support\IndianMobileNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

class AuthController extends Controller
{
    use ResolvesPortalStudent;

    public function showLogin(StudentAuthService $auth, WhatsAppOtpService $otp): View|RedirectResponse
    {
        if (session()->has('student_portal_id')) {
            return redirect()->route('portal.dashboard');
        }

        return view('portal.login', [
            'loginHint' => $auth->portalLoginHint(),
            'otpAvailable' => $otp->isAvailable(),
            'otpOnly' => ! $otp->passwordLoginAllowed(),
            'otpSent' => (bool) session('otp_sent'),
            'otpMobile' => session('otp_mobile', old('mobile')),
            'loginTab' => session('login_tab', request('tab', $otp->isAvailable() ? 'otp' : 'password')),
        ]);
    }

    public function login(Request $request, StudentAuthService $auth, WhatsAppOtpService $otp): RedirectResponse
    {
        if (! $otp->passwordLoginAllowed()) {
            return back()
                ->withInput($request->only('mobile'))
                ->with('login_tab', 'otp')
                ->withErrors(['mobile' => 'Password login is disabled. Use WhatsApp OTP.']);
        }

        $mobile = IndianMobileNumber::normalize($request->input('mobile'));

        if ($mobile === null) {
            return back()
                ->withInput($request->only('mobile'))
                ->with('login_tab', 'password')
                ->withErrors(['mobile' => 'Enter a valid 10-digit mobile number (with or without +91).']);
        }

        $request->merge(['mobile' => $mobile]);

        $data = $request->validate([
            'mobile' => ['required', 'regex:/^[6-9]\d{9}$/'],
            'password' => ['required', 'string', 'min:4', 'max:64'],
        ], [
            'mobile.regex' => 'Enter a valid 10-digit mobile number.',
        ]);

        $lockKey = 'portal-password-login:'.$data['mobile'];

        if (RateLimiter::tooManyAttempts($lockKey, 5)) {
            $minutes = max(1, (int) ceil(RateLimiter::availableIn($lockKey) / 60));

            return back()
                ->withInput($request->only('mobile'))
                ->with('login_tab', 'password')
                ->withErrors(['password' => "Too many wrong password attempts. Please wait {$minutes} minute(s) or use WhatsApp OTP."]);
        }

        if ($auth->findStudentsByLoginMobile($data['mobile'])->isEmpty()) {
            RateLimiter::hit($lockKey, 900);

            return back()
                ->withInput($request->only('mobile'))
                ->with('login_tab', 'password')
                ->withErrors(['mobile' => 'This mobile number is not saved on any student. Check Mobile or Alternate mobile on the student profile.']);
        }

        $student = $auth->login($data['mobile'], $data['password']);

        if (! $student) {
            RateLimiter::hit($lockKey, 900);

            return back()
                ->withInput($request->only('mobile'))
                ->with('login_tab', 'password')
                ->withErrors(['password' => 'Wrong password. Use the Default student portal password from Setup → Institute settings.']);
        }

        RateLimiter::clear($lockKey);

        return $this->completePortalLogin($request, $student->id, $data['mobile']);
    }

    public function sendLoginOtp(
        Request $request,
        StudentAuthService $auth,
        WhatsAppOtpService $otp,
    ): RedirectResponse {
        $mobile = IndianMobileNumber::normalize($request->input('mobile'));

        if ($mobile === null) {
            return back()
                ->withInput($request->only('mobile'))
                ->with('login_tab', 'otp')
                ->withErrors(['mobile' => 'Enter a valid 10-digit mobile number (with or without +91).']);
        }

        $request->merge(['mobile' => $mobile]);

        $request->validate([
            'mobile' => ['required', 'regex:/^[6-9]\d{9}$/'],
        ], [
            'mobile.regex' => 'Enter a valid 10-digit mobile number.',
        ]);

        $student = $auth->findStudentByMobile($mobile);

        if (! $student) {
            return back()
                ->withInput($request->only('mobile'))
                ->with('login_tab', 'otp')
                ->withErrors(['mobile' => 'This mobile is not registered as a student or parent number on the portal.']);
        }

        $result = $otp->send($mobile, WhatsAppOtpService::PURPOSE_STUDENT, $student->name);

        if (! $result['success']) {
            return back()
                ->withInput($request->only('mobile'))
                ->with('login_tab', 'otp')
                ->withErrors(['mobile' => $result['message']]);
        }

        return back()
            ->with('login_tab', 'otp')
            ->with('otp_sent', true)
            ->with('otp_mobile', $mobile)
            ->with('otp_success', $result['message'].' Enter the 4-digit code below.');
    }

    public function verifyLoginOtp(
        Request $request,
        StudentAuthService $auth,
        WhatsAppOtpService $otp,
    ): RedirectResponse {
        $mobile = IndianMobileNumber::normalize($request->input('mobile'));

        if ($mobile === null) {
            return back()
                ->with('login_tab', 'otp')
                ->with('otp_sent', true)
                ->withErrors(['mobile' => 'Enter a valid 10-digit mobile number.']);
        }

        $request->merge(['mobile' => $mobile]);

        $data = $request->validate([
            'mobile' => ['required', 'regex:/^[6-9]\d{9}$/'],
            'otp' => ['required', 'string', 'size:4', 'regex:/^\d{4}$/'],
        ], [
            'otp.size' => 'OTP must be 4 digits.',
            'otp.regex' => 'OTP must be 4 digits.',
        ]);

        if (! $otp->verify($data['mobile'], WhatsAppOtpService::PURPOSE_STUDENT, $data['otp'])) {
            return back()
                ->withInput($request->only('mobile'))
                ->with('login_tab', 'otp')
                ->with('otp_sent', true)
                ->with('otp_mobile', $mobile)
                ->withErrors(['otp' => 'Invalid or expired OTP. Please request a new one.']);
        }

        $student = $auth->loginWithVerifiedOtp($data['mobile']);

        if (! $student) {
            return back()
                ->with('login_tab', 'otp')
                ->withErrors(['mobile' => 'This mobile number is not registered on the student portal.']);
        }

        return $this->completePortalLogin($request, $student->id, $data['mobile']);
    }

    public function changePassword(Request $request, StudentAuthService $auth): RedirectResponse
    {
        $student = $this->portalStudent();

        $data = $request->validate([
            'current_password' => ['required', 'string', 'max:64'],
            'password' => ['required', 'string', 'min:6', 'max:64', 'confirmed'],
        ]);

        if (! $auth->changePassword($student, $data['current_password'], $data['password'])) {
            return redirect()
                ->to(route('portal.dashboard').'#more')
                ->withErrors([
                    'current_password' => 'Current password is incorrect.',
                ]);
        }

        return redirect()
            ->to(route('portal.dashboard').'#more')
            ->with('portal_success', 'Your portal password has been updated.');
    }

    public function logout(Request $request): RedirectResponse
    {
        $request->session()->forget(['student_portal_id', 'portal_login_mobile']);
        $request->session()->regenerate(true);
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }

    public function switchChild(Request $request, StudentAuthService $auth): RedirectResponse
    {
        $loginMobile = (string) session('portal_login_mobile', '');
        $data = $request->validate([
            'student_id' => ['required', 'integer'],
        ]);

        $student = Student::query()->find($data['student_id']);

        if (! $student || $loginMobile === '' || ! $auth->studentAccessibleWithLoginMobile($student, $loginMobile)) {
            return back()->withErrors(['student_id' => 'That student is not linked to this login.']);
        }

        session(['student_portal_id' => $student->id]);

        return redirect()
            ->route('portal.dashboard')
            ->with('portal_success', 'Switched to '.$student->name.'.');
    }

    protected function completePortalLogin(Request $request, int $studentId, ?string $loginMobile = null): RedirectResponse
    {
        $mobile = $loginMobile
            ?? IndianMobileNumber::normalize((string) $request->input('mobile'))
            ?? (string) session('otp_mobile', '');

        $intended = $request->session()->pull('portal_intended_url');

        // Rotate session ID to prevent session fixation attacks (without clearing staff auth if present).
        $request->session()->regenerate();
        $request->session()->put([
            'student_portal_id' => $studentId,
            'portal_login_mobile' => $mobile !== '' ? $mobile : null,
        ]);

        if (filled($intended) && str_starts_with((string) $intended, url('/portal'))) {
            return redirect()->to((string) $intended);
        }

        return redirect()->route('portal.dashboard');
    }
}
