<?php

/**
 * Token de revisión (opción HCS_REVIEW): acceso temporal a la API REST
 * /wp-json/hcs/v1/review/* para diagnosticar la integración desde fuera.
 *
 * Se guarda solo el hash del token; el token se muestra una vez al generarlo.
 * Alcance «read» = solo lectura; «test» = además puede enviar feeds de prueba,
 * consultar feeds, procesar la cola y llenar equivalencias vacías (POST /review/maps).
 */
class HCS_USE_DATA_REVIEW extends HCS_USE_DATA_BASE
{
    protected $KEY = HCS_REVIEW;

    const SCOPES = ['read' => 'Solo lectura', 'test' => 'Lectura y pruebas (envía feeds a Homecenter y llena equivalencias vacías)'];
    const HOURS = [24 => '24 horas', 72 => '3 días', 168 => '7 días'];

    /**
     * @return string Token en claro (solo se devuelve aquí).
     */
    public function generate($scope, $hours)
    {
        $scope = isset(self::SCOPES[$scope]) ? $scope : 'read';
        $hours = isset(self::HOURS[(int) $hours]) ? (int) $hours : 24;
        $token = 'hcs_' . wp_generate_password(40, false, false);
        $this->DATA = [
            'hash' => hash('sha256', $token),
            'scope' => $scope,
            'created' => time(),
            'expires' => time() + $hours * HOUR_IN_SECONDS,
            'last_used' => 0,
            'uses' => 0,
        ];
        $this->save();

        return $token;
    }

    public function revoke()
    {
        $this->DATA = [];
        $this->save();
    }

    /**
     * @return array{active:bool,scope:string,created:int,expires:int,last_used:int,uses:int}
     */
    public function info()
    {
        $d = is_array($this->DATA) ? $this->DATA : [];

        return [
            'active' => !empty($d['hash']) && (int) ($d['expires'] ?? 0) > time(),
            'scope' => (string) ($d['scope'] ?? ''),
            'created' => (int) ($d['created'] ?? 0),
            'expires' => (int) ($d['expires'] ?? 0),
            'last_used' => (int) ($d['last_used'] ?? 0),
            'uses' => (int) ($d['uses'] ?? 0),
        ];
    }

    /**
     * ¿El token es válido (y permite pruebas si $test)? Registra el uso.
     */
    public function check($token, $test = false)
    {
        $d = is_array($this->DATA) ? $this->DATA : [];
        $token = (string) $token;
        if ('' === $token || empty($d['hash']) || (int) ($d['expires'] ?? 0) <= time()) {
            return false;
        }
        if (!hash_equals((string) $d['hash'], hash('sha256', $token))) {
            return false;
        }
        if ($test && 'test' !== ($d['scope'] ?? '')) {
            return false;
        }
        $d['last_used'] = time();
        $d['uses'] = (int) ($d['uses'] ?? 0) + 1;
        $this->DATA = $d;
        $this->save();

        return true;
    }
}
