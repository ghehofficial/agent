<?php

namespace App\Agent\Engine;

use App\Agent\Tools\ConnectorTools;
use App\Models\Connector;
use App\Models\System;
use App\Models\User;

/**
 * What a run may use, as picked in a form: system ids, and connectors as
 * "connector:kind". Anything not owned by the user is dropped.
 */
final class Picks
{
    /**
     * @param  list<int|string>|null  $picks
     * @return array{systems: list<int>, connectors: list<string>}
     */
    public static function split(?array $picks, ?User $user): array
    {
        $ids = [];
        $kinds = [];
        foreach ($picks ?? [] as $p) {
            if (is_string($p) && str_starts_with($p, 'connector:')) {
                $kinds[] = substr($p, 10);
            } elseif (is_numeric($p)) {
                $ids[] = (int) $p;
            }
        }
        $systems = System::query()->whereIn('id', $ids)
            ->where(fn ($q) => $q->whereNull('user_id')->when($user, fn ($q) => $q->orWhere('user_id', $user->id)))
            ->pluck('id')->all();
        $connectors = $user ? Connector::query()->where('user_id', $user->id)->whereIn('kind', $kinds)->pluck('kind')->all() : [];

        return ['systems' => array_values($systems), 'connectors' => array_values($connectors)];
    }

    /**
     * Everything a user can pick, for forms.
     *
     * @return list<array{value: string, label: string, kind: string}>
     */
    public static function options(?User $user): array
    {
        $out = [];
        $systems = System::query()->withCount('tools')
            ->where(fn ($q) => $q->whereNull('user_id')->when($user, fn ($q) => $q->orWhere('user_id', $user->id)))
            ->orderByRaw('user_id is null')->orderBy('name')->get();
        foreach ($systems as $s) {
            $out[] = ['value' => (string) $s->id, 'label' => $s->name, 'kind' => $s->kind];
        }
        foreach ($user ? Connector::query()->where('user_id', $user->id)->where('kind', '!=', 'whatsapp')->get() : [] as $c) {
            $out[] = ['value' => 'connector:'.$c->kind, 'label' => ConnectorTools::LABELS[$c->kind], 'kind' => 'connector'];
        }

        return $out;
    }
}
