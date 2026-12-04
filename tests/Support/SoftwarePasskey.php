<?php

namespace Tests\Support;

/**
 * Un autenticatore WebAuthn "finto", scritto a mano per i test.
 *
 * Fa quello che farebbe il telefono di un utente: crea una coppia di chiavi
 * ES256, risponde alla registrazione (attestation "none", come configurato
 * nel controller) e firma le asserzioni di login. Non usa la libreria
 * web-auth/webauthn-lib, di proposito: se la usasse, un difetto della
 * libreria lo avrebbe anche il test e nessuno se ne accorgerebbe.
 */
final class SoftwarePasskey
{
    public string $credentialId;

    public int $counter = 0;

    /** @var \OpenSSLAsymmetricKey */
    private $key;

    /** Passkey sincronizzata (iCloud, Google): i flag BE e BS sono accesi. */
    public bool $synced = false;

    private function __construct(string $credentialId, $key, int $counter = 0, bool $synced = false)
    {
        $this->credentialId = $credentialId;
        $this->key          = $key;
        $this->counter      = $counter;
        $this->synced       = $synced;
    }

    private function backupFlags(): int
    {
        return $this->synced ? (0x08 | 0x10) : 0;   // BE | BS
    }

    public static function generate(bool $synced = false): self
    {
        $key = openssl_pkey_new([
            'curve_name'       => 'prime256v1',
            'private_key_type' => OPENSSL_KEYTYPE_EC,
        ]);

        return new self(random_bytes(32), $key, 0, $synced);
    }

    public static function restore(string $credentialIdB64, string $pem, int $counter, bool $synced = false): self
    {
        return new self(self::b64d($credentialIdB64), openssl_pkey_get_private($pem), $counter, $synced);
    }

    public function credentialIdB64(): string
    {
        return self::b64($this->credentialId);
    }

    public function privatePem(): string
    {
        openssl_pkey_export($this->key, $pem);

        return $pem;
    }

    // ── Registrazione ────────────────────────────────────────────────────────

    /**
     * @param array $options  le opzioni JSON restituite da /webauthn/register/options
     * @return array          il corpo da postare su /webauthn/register/verify
     */
    public function register(array $options, string $origin, ?string $rpId = null, array $mutate = []): array
    {
        $rpId = $rpId ?? $options['rp']['id'];

        $clientData = json_encode([
            'type'        => 'webauthn.create',
            'challenge'   => $mutate['challenge'] ?? $options['challenge'],
            'origin'      => $origin,
            'crossOrigin' => false,
        ]);

        $authData = hash('sha256', $rpId, true)
            . chr(0x45 | $this->backupFlags())    // UP | UV | AT (+ BE/BS)
            . pack('N', $this->counter)
            . str_repeat("\0", 16)              // AAGUID
            . pack('n', strlen($this->credentialId))
            . $this->credentialId
            . $this->coseKey();

        $attestationObject = self::cborMap([
            ['fmt', 'none'],
            ['attStmt', []],
            ['authData', new CborBytes($authData)],
        ]);

        return [
            'id'       => $this->credentialIdB64(),
            'rawId'    => $this->credentialIdB64(),
            'type'     => 'public-key',
            'response' => [
                'clientDataJSON'    => self::b64($clientData),
                'attestationObject' => self::b64($attestationObject),
                'transports'        => ['internal'],
            ],
        ];
    }

    // ── Login / conferma ─────────────────────────────────────────────────────

    /**
     * @param array       $options     le opzioni JSON di login/switch/confirm
     * @param string|null $userHandle  l'id utente come lo restituirebbe il telefono
     * @param array       $mutate      difetti da iniettare: origin, rp_id, challenge,
     *                                 bad_signature, counter, uv, up
     */
    public function assert(array $options, ?string $userHandle, string $origin, array $mutate = []): array
    {
        $this->counter = $mutate['counter'] ?? $this->counter + 1;

        $rpId = $mutate['rp_id'] ?? $options['rpId'];

        $clientData = json_encode([
            'type'        => 'webauthn.get',
            'challenge'   => $mutate['challenge'] ?? $options['challenge'],
            'origin'      => $mutate['origin'] ?? $origin,
            'crossOrigin' => false,
        ]);

        $flags = $this->backupFlags();
        if ($mutate['up'] ?? true) {
            $flags |= 0x01;
        }
        if ($mutate['uv'] ?? true) {
            $flags |= 0x04;
        }

        $authData = hash('sha256', $rpId, true) . chr($flags) . pack('N', $this->counter);

        openssl_sign($authData . hash('sha256', $clientData, true), $signature, $this->key, OPENSSL_ALGO_SHA256);
        if ($mutate['bad_signature'] ?? false) {
            $signature[strlen($signature) - 1] = chr(ord($signature[strlen($signature) - 1]) ^ 0xFF);
        }

        return [
            'id'       => $this->credentialIdB64(),
            'rawId'    => $this->credentialIdB64(),
            'type'     => 'public-key',
            'response' => array_filter([
                'clientDataJSON'    => self::b64($clientData),
                'authenticatorData' => self::b64($authData),
                'signature'         => self::b64($signature),
                'userHandle'        => $userHandle === null ? null : self::b64($userHandle),
            ], fn ($v) => $v !== null),
        ];
    }

    // ── CBOR / COSE minimale ─────────────────────────────────────────────────

    private function coseKey(): string
    {
        $ec = openssl_pkey_get_details($this->key)['ec'];

        return self::cborMap([
            [1, 2],                                                    // kty: EC2
            [3, -7],                                                   // alg: ES256
            [-1, 1],                                                   // crv: P-256
            [-2, new CborBytes(str_pad($ec['x'], 32, "\0", STR_PAD_LEFT))],
            [-3, new CborBytes(str_pad($ec['y'], 32, "\0", STR_PAD_LEFT))],
        ]);
    }

    /** @param array<int, array{0: mixed, 1: mixed}> $pairs */
    private static function cborMap(array $pairs): string
    {
        $out = self::head(5, count($pairs));
        foreach ($pairs as [$k, $v]) {
            $out .= self::cbor($k) . self::cbor($v);
        }

        return $out;
    }

    private static function cbor(mixed $v): string
    {
        return match (true) {
            $v instanceof CborBytes => self::head(2, strlen($v->bytes)) . $v->bytes,
            is_int($v) && $v >= 0   => self::head(0, $v),
            is_int($v)              => self::head(1, -1 - $v),
            is_string($v)           => self::head(3, strlen($v)) . $v,
            is_array($v) && $v === [] => self::head(5, 0),
            default                 => throw new \InvalidArgumentException('CBOR: tipo non gestito'),
        };
    }

    private static function head(int $major, int $n): string
    {
        $m = $major << 5;

        return match (true) {
            $n < 24      => chr($m | $n),
            $n < 256     => chr($m | 24) . chr($n),
            $n < 65536   => chr($m | 25) . pack('n', $n),
            default      => chr($m | 26) . pack('N', $n),
        };
    }

    public static function b64(string $d): string
    {
        return rtrim(strtr(base64_encode($d), '+/', '-_'), '=');
    }

    public static function b64d(string $d): string
    {
        return base64_decode(strtr($d, '-_', '+/') . str_repeat('=', (4 - strlen($d) % 4) % 4));
    }
}

/** Marca una stringa come "byte string" CBOR (e non come testo). */
final class CborBytes
{
    public function __construct(public string $bytes)
    {
    }
}
