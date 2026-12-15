<?php

namespace App\Support;

use App\Models\User;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/**
 * Two-step sign-in with an authenticator app (Google Authenticator, Microsoft
 * Authenticator and the like): a 6-digit code that changes every 30 seconds,
 * or one of the single-use recovery codes.
 */
class TwoFactor
{
    public const RECOVERY_CODES = 8;

    private Google2FA $google2fa;

    public function __construct()
    {
        $this->google2fa = new Google2FA;
    }

    public function newSecret(): string
    {
        return $this->google2fa->generateSecretKey(32);
    }

    /** The QR code the authenticator app scans, as inline SVG. */
    public function qrSvg(User $user, string $secret): string
    {
        $url = $this->google2fa->getQRCodeUrl(config('app.name'), $user->email, $secret);
        $writer = new Writer(new ImageRenderer(new RendererStyle(200, 1), new SvgImageBackEnd()));

        return preg_replace('/^<\?xml[^>]*>\s*/', '', $writer->writeString($url));
    }

    /**
     * Checks a 6-digit code. Returns its time step, or null if wrong. A code
     * whose step isn't after $lastStep was already used and is refused.
     */
    public function verify(string $secret, string $code, ?int $lastStep = null): ?int
    {
        $code = preg_replace('/\s+/', '', $code);
        if (!preg_match('/^\d{6}$/', $code)) {
            return null;
        }
        // One step either way allows for a phone clock a little off. (Pass 0, not
        // null, for "no code used yet": with null the library returns true, not the step.)
        $step = $this->google2fa->verifyKeyNewer($secret, $code, $lastStep ?? 0, 1);

        return $step === false ? null : (int) $step;
    }

    /** @return string[] e.g. "k3f9-2mxq" */
    public function newRecoveryCodes(): array
    {
        return collect(range(1, self::RECOVERY_CODES))
            ->map(fn () => Str::lower(Str::random(4) . '-' . Str::random(4)))
            ->all();
    }

    /**
     * Signs the user's second step: a current code, or an unused recovery code
     * (which is then used up). Saves the user. Returns false if neither matched.
     */
    public function attempt(User $user, string $input): bool
    {
        $step = $this->verify($user->two_factor_secret, $input, $user->two_factor_last_step);
        if ($step !== null) {
            $user->two_factor_last_step = $step;
            $user->save();

            return true;
        }

        $input = Str::lower(trim($input));
        $codes = $user->two_factor_recovery_codes ?? [];
        foreach ($codes as $i => $code) {
            if (hash_equals($code, $input)) {
                unset($codes[$i]);
                $user->two_factor_recovery_codes = array_values($codes);
                $user->save();
                Audit::as($user->username, fn () => Audit::record('user.recovery_code_used',
                    "{$user->username} signed in with a recovery code (" . count($codes) . ' left)', 'user', $user->username));

                return true;
            }
        }

        return false;
    }
}
