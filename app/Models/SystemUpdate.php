<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;

/**
 * Novedad de Glamora: una actualización del sistema que ven todas las
 * empresas activas en la campanita y en el historial de novedades.
 *
 * - Es de la plataforma (sin company_id). La carga el super admin o el
 *   script .sql de cada entrega (idempotente por `code`).
 * - `permission`: si tiene uno, solo la ve quien lo tiene en su salón.
 * - `published_at` en el futuro: queda programada y no se ve hasta esa fecha.
 * - No leída: publicada después de users.updates_seen_at.
 */
class SystemUpdate extends Model
{
    protected $fillable = ['code', 'title', 'body', 'kind', 'permission', 'link', 'published_at', 'active'];

    protected $casts = [
        'published_at' => 'datetime',
        'active'       => 'boolean',
    ];

    /** Tipo => [etiqueta, ícono, clase del badge]. */
    public const KINDS = [
        'nuevo'      => ['Nuevo', 'bi-stars', 'text-bg-primary'],
        'mejora'     => ['Mejora', 'bi-arrow-up-circle', 'text-bg-success'],
        'correccion' => ['Corrección', 'bi-wrench-adjustable', 'text-bg-secondary'],
    ];

    /** Publicadas y activas (sin filtrar por permiso). */
    public function scopePublished(Builder $q): Builder
    {
        return $q->where('active', true)->where('published_at', '<=', now());
    }

    /** Las que puede ver el usuario en su salón, de la más nueva a la más vieja. */
    public static function visibleTo(User $user, ?Company $company)
    {
        $all = static::published()->orderByDesc('published_at')->orderByDesc('id')->get();
        if ($user->is_super_admin) {
            return $all;
        }
        // Los permisos se leen una sola vez, y solo si alguna novedad los pide.
        $perms = $all->contains(fn (self $u) => $u->permission) && $company ? $company->getPermissionsForUser($user) : [];

        return $all->filter(fn (self $u) => !$u->permission || in_array($u->permission, $perms, true))->values();
    }

    /** Desde cuándo son «no leídas» para el usuario (las anteriores a su alta no cuentan). */
    public static function seenMark(User $user)
    {
        return $user->updates_seen_at ?? $user->created_at;
    }

    public function isUnreadFor(User $user): bool
    {
        $mark = static::seenMark($user);

        return !$mark || $this->published_at->gt($mark);
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind][0] ?? ucfirst((string) $this->kind);
    }

    public function kindIcon(): string
    {
        return self::KINDS[$this->kind][1] ?? 'bi-info-circle';
    }

    public function kindBadge(): string
    {
        return self::KINDS[$this->kind][2] ?? 'text-bg-secondary';
    }

    /** Enlace «Ver más» absoluto (una ruta como /admin/reports se completa con el dominio). */
    public function linkUrl(): ?string
    {
        if (!$this->link) {
            return null;
        }

        return preg_match('#^https?://#i', $this->link) ? $this->link : url($this->link);
    }

    /**
     * Cuerpo en HTML seguro: párrafos separados por línea en blanco y las
     * líneas que empiezan con «- » como viñetas.
     */
    public function bodyHtml(): HtmlString
    {
        $html = '';
        foreach (preg_split("/\R\s*\R/", trim((string) $this->body)) as $block) {
            $lines = preg_split("/\R/", trim($block));
            $list = [];
            $text = [];
            $flush = function () use (&$html, &$list, &$text) {
                if ($text) {
                    $html .= '<p>' . implode('<br>', $text) . '</p>';
                    $text = [];
                }
                if ($list) {
                    $html .= '<ul>' . implode('', array_map(fn ($l) => "<li>$l</li>", $list)) . '</ul>';
                    $list = [];
                }
            };
            foreach ($lines as $line) {
                $line = trim($line);
                if ($line === '') {
                    continue;
                }
                if (preg_match('/^[-•*]\s+(.*)$/u', $line, $m)) {
                    if ($text) {
                        $flush();
                    }
                    $list[] = e($m[1]);
                } else {
                    if ($list) {
                        $flush();
                    }
                    $text[] = e($line);
                }
            }
            $flush();
        }

        return new HtmlString($html);
    }

    /** Para la API: lo que la app necesita para mostrarla. */
    public function toCard(User $user): array
    {
        return [
            'id'           => $this->id,
            'title'        => $this->title,
            'body'         => (string) $this->body,
            'kind'         => $this->kind,
            'kind_label'   => $this->kindLabel(),
            'link'         => $this->linkUrl(),
            'published_at' => $this->published_at->toDateString(),
            'unread'       => $this->isUnreadFor($user),
        ];
    }
}
