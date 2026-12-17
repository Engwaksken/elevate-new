<?php

namespace App\Support;

use App\Models\AdministrationEntry;
use App\Models\AssetCategory;
use App\Models\RoomBooking;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/** Who may open the office administration registers and stores, and the menu each person sees. */
final class AdministrationAccess
{
    /** False until the migration has run, so the links stay hidden. */
    public static function ready(): bool
    {
        return Schema::hasTable('administration_entries');
    }

    public static function views(?User $user): bool
    {
        return $user !== null && $user->isStaff() && $user->hasAnyPermission(['administration.view', 'administration.manage']);
    }

    public static function manages(?User $user): bool
    {
        return $user !== null && $user->isStaff() && $user->hasPermission('administration.manage');
    }

    public static function opens(User $user, string $register): bool
    {
        $definition = config("administration.registers.{$register}");

        return $definition !== null && (empty($definition['restricted']) ? self::views($user) : self::manages($user));
    }

    public static function viewsStock(?User $user): bool
    {
        return self::views($user) || ($user !== null && $user->isStaff() && $user->hasAnyPermission(['assets.view', 'assets.manage']));
    }

    public static function managesStock(?User $user): bool
    {
        return self::manages($user) || ($user !== null && $user->isStaff() && $user->hasPermission('assets.manage'));
    }

    /**
     * The sections with the items this person may open, and how many entries need attention in each.
     *
     * @return array<string, array{label:string,icon:string,items:list<array>}>
     */
    public static function menu(User $user): array
    {
        if (! self::ready() || ! self::views($user)) {
            return [];
        }
        $open = AdministrationEntry::open()->get(['register', 'category', 'status', 'due_date']);
        $furniture = AssetCategory::where('name', 'like', '%urniture%')->value('id');
        $menu = [];
        foreach (config('administration.sections') as $key => [$label, $icon, $items]) {
            $rows = [];
            foreach ($items as $name => $item) {
                [$itemIcon, $register] = $item;
                $query = $item[2] ?? [];
                if ($register) {
                    if (! self::opens($user, $register)) {
                        continue;
                    }
                    $mine = $open->where('register', $register);
                    foreach ($query as $field => $value) {
                        $mine = $mine->where($field, $value);
                    }
                    $rows[] = ['label' => $name, 'icon' => $itemIcon, 'register' => $register, 'query' => $query, 'url' => route('admin.administration.registers.index', [$register, 'area' => $key] + $query),
                        'count' => $mine->count(), 'late' => $mine->filter(fn ($e) => $e->due_date && $e->due_date->lt(today()))->count()];

                    continue;
                }
                if (! Route::has($item[3]) || ($item[3] === 'admin.rooms.index' && ! RoomBooking::ready()) || (isset($item[4]) && ! $user->hasAnyPermission($item[4]))) {
                    continue;
                }
                if (($query['category'] ?? null) === 'furniture') {
                    $query = array_filter(['category' => $furniture]);
                }
                $rows[] = ['label' => $name, 'icon' => $itemIcon, 'register' => null, 'query' => $query, 'url' => route($item[3], $query), 'count' => null, 'late' => 0];
            }
            $menu[$key] = ['label' => $label, 'icon' => $icon, 'items' => $rows];
        }

        return $menu;
    }
}
