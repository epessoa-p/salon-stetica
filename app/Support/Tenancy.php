<?php

namespace App\Support;

use App\Models\CompanySetting;

/**
 * Guarda la empresa activa del request (tenant actual).
 * null = sin filtro (super admin o CLI) → ve/gestiona todas las empresas.
 *
 * Al fijar la empresa, la hora del sistema pasa a ser la del salón (su zona
 * horaria en Preferencias): now(), today(), "hoy" de agenda, caja, asistencia
 * y reportes. La base guarda la hora de pared del salón, sin zona, como hasta
 * ahora; cada registro pertenece a una sola empresa y se lee con su hora.
 */
class Tenancy
{
    protected ?int $companyId = null;

    /** Zona del sistema (APP_TIMEZONE), tomada antes de cualquier cambio. */
    protected static ?string $defaultTimezone = null;

    public static function defaultTimezone(): string
    {
        return static::$defaultTimezone ??= (string) config('app.timezone', 'UTC');
    }

    public function set(?int $companyId): void
    {
        $this->companyId = $companyId;
        $this->applyTimezone();
    }

    /** Hora del salón activo, o la del sistema si no hay empresa. */
    protected function applyTimezone(): void
    {
        $tz = static::defaultTimezone();
        if ($this->companyId) {
            $tz = CompanySetting::current($this->companyId)->timezoneName();
        }

        if (date_default_timezone_get() !== $tz || config('app.timezone') !== $tz) {
            date_default_timezone_set($tz);
            config(['app.timezone' => $tz]);
        }
    }

    public function id(): ?int
    {
        return $this->companyId;
    }

    public function check(): bool
    {
        return $this->companyId !== null;
    }

    public function forget(): void
    {
        $this->companyId = null;
        $this->applyTimezone();
    }
}
