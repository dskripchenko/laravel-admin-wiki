<?php

declare(strict_types=1);

namespace Dskripchenko\LaravelAdminWiki\Support;

use Dskripchenko\LaravelAdminWiki\Contracts\UserDirectory;
use Illuminate\Database\Eloquent\Model;

/**
 * Reads names from `admin-wiki.users.model`, or the panel's user model.
 */
class EloquentUserDirectory implements UserDirectory
{
    public function names(array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids, static fn (string $id): bool => $id !== '')));
        $model = config('admin-wiki.users.model') ?? config('admin.auth.model');
        if ($ids === [] || ! is_string($model) || ! is_subclass_of($model, Model::class)) {
            return [];
        }
        /** @var list<string> $attributes */
        $attributes = (array) config('admin-wiki.users.name_attributes', ['name', 'email']);

        $names = [];
        foreach ($model::query()->whereKey($ids)->get() as $user) {
            foreach ($attributes as $attribute) {
                $value = $user->getAttribute($attribute);
                if (is_string($value) && $value !== '') {
                    $key = $user->getKey();
                    $names[is_scalar($key) ? (string) $key : ''] = $value;
                    break;
                }
            }
        }

        return $names;
    }
}
