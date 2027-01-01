<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\CustomerSecurity;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use PragmaRX\Google2FA\Google2FA;

final class CustomerSecurityController extends Controller
{
    public function access(Request $request)
    {
        abort_if(config('app.inquiry_only'), 403);
        $data = $request->validate([
            'access_mode'=>'required|in:open,existing,inquiry',
            'current_password'=>'required|string|current_password',
        ]);
        DB::table('customer_security')->where('id', 1)->update(['access_mode'=>$data['access_mode']]);
        return redirect('/admin/settings')->with('access_notice', 'Customer access saved.');
    }

    public function settings(Request $request)
    {
        $request->validate([
            'require_email'=>'required|boolean', 'require_totp'=>'required|boolean',
            'current_password'=>'required|string|current_password',
        ]);
        if ($request->boolean('require_email') && app()->isProduction() && in_array(config('mail.default'), ['log','array'])) {
            throw ValidationException::withMessages(['require_email'=>'Connect a delivery mailer before requiring verified email.']);
        }
        DB::table('customer_security')->where('id', 1)->update([
            'require_email'=>$request->boolean('require_email'),
            'require_totp'=>$request->boolean('require_totp'),
            'revision'=>DB::raw('revision + 1'),
        ]);
        return redirect('/admin/settings')->with('admin_notice', 'Customer security settings saved.');
    }

    public function show(Request $request, Google2FA $otp)
    {
        if ($request->header('X-Inertia')) return \Inertia\Inertia::location('/security');
        $step = CustomerSecurity::pending($request);
        $encryptedCodes = $request->session()->pull('security.codes');
        $codes = $encryptedCodes ? Crypt::decrypt($encryptedCodes) : null;
        if (!$step && !$codes) return redirect('/profile');
        $key = $qr = null;
        if ($step === 'totp' && !DB::table('customer_factors')->where('user_id', $request->user()->id)->exists()) {
            $session = $request->session();
            if ($session->get('security.until', 0) <= time()) {
                $session->put('security.setup', Crypt::encryptString($otp->generateSecretKey(32)));
                $session->put('security.until', time()+600);
            }
            $key = Crypt::decryptString($session->get('security.setup'));
            $label = rawurlencode('Shoreline Stack:'.$request->user()->email);
            $uri = "otpauth://totp/$label?secret=$key&issuer=Shoreline%20Stack";
            $writer = new Writer(new ImageRenderer(new RendererStyle(240), new SvgImageBackEnd));
            $qr = base64_encode($writer->writeString($uri));
        }
        return response()->view('security', compact('step','codes','key','qr'))
            ->header('Cache-Control','private, no-store')->header('Referrer-Policy','no-referrer');
    }

    public function verify(Request $request, Google2FA $otp)
    {
        abort_unless(CustomerSecurity::pending($request) === 'totp', 403);
        $id = $request->user()->id;
        $revision = CustomerSecurity::policy()->revision;
        $input = $request->input('code');
        $code = is_string($input) ? trim($input) : '';
        $session = $request->session();
        $codes = DB::transaction(function () use ($id,$otp,$code,$session) {
            User::lockForUpdate()->findOrFail($id);
            $query = DB::table('customer_factors')->where('user_id', $id);
            $factor = $query->lockForUpdate()->first();
            if (!$factor && $session->get('security.until', 0) <= time()) {
                throw ValidationException::withMessages(['code'=>'Setup expired. Scan the new QR code.']);
            }
            $encrypted = $factor?->secret ?? $session->get('security.setup');
            $step = preg_match('/^[0-9]{6}$/D', $code)
                ? $otp->verifyKeyNewer(Crypt::decryptString($encrypted), $code, $factor?->last_step ?? 0, 1)
                : false;
            if ($step === false) {
                $hashes = $factor ? json_decode($factor->recovery_hashes, true) : [];
                $index = array_search(hash('sha256', $code), $hashes, true);
                if ($index === false) throw ValidationException::withMessages(['code'=>'Invalid or already used code. Try a fresh code.']);
                unset($hashes[$index]);
                $query->update(['recovery_hashes'=>json_encode(array_values($hashes)), 'updated_at'=>now()]);
                return null;
            }
            if ($factor) {
                $query->update(['last_step'=>$step, 'updated_at'=>now()]);
                return null;
            }
            $codes = array_map(fn()=>bin2hex(random_bytes(16)), range(1,8));
            DB::table('customer_factors')->insert([
                'user_id'=>$id, 'secret'=>$encrypted, 'last_step'=>$step,
                'recovery_hashes'=>json_encode(array_map(fn($v)=>hash('sha256',$v), $codes)),
                'created_at'=>now(), 'updated_at'=>now(),
            ]);
            return $codes;
        });
        $session->regenerate(true);
        $session->forget('security');
        $session->put('security.passed', "$id:$revision");
        if ($codes) $session->put('security.codes', Crypt::encrypt($codes));
        return redirect($codes ? '/security' : '/profile');
    }
}
