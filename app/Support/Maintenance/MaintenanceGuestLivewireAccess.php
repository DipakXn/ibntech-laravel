<?php

namespace App\Support\Maintenance;

use Filament\Auth\MultiFactor\MultiFactorChallenge;
use Filament\Auth\Pages\Login;
use Filament\Auth\Pages\PasswordReset\RequestPasswordReset;
use Filament\Auth\Pages\PasswordReset\ResetPassword;
use Illuminate\Http\Request;
use Livewire\Exceptions\ComponentNotFoundException;

class MaintenanceGuestLivewireAccess
{
    /**
     * @return list<class-string>
     */
    private static function allowedBaseClasses(): array
  {
        return [
            Login::class,
            RequestPasswordReset::class,
            ResetPassword::class,
            MultiFactorChallenge::class,
        ];
    }

    public static function allows(Request $request): bool
    {
        $components = $request->input('components');

        if (! is_array($components) || $components === []) {
            return false;
        }

        foreach ($components as $component) {
            if (! is_array($component) || ! is_string($component['snapshot'] ?? null)) {
                return false;
            }

            if (! self::snapshotTargetsAllowedAuthComponent($component['snapshot'])) {
                return false;
            }
        }

        return true;
    }

    private static function snapshotTargetsAllowedAuthComponent(string $snapshotJson): bool
    {
        try {
            $snapshot = json_decode($snapshotJson, true, flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return false;
        }

        $name = $snapshot['memo']['name'] ?? null;

        if (! is_string($name) || $name === '') {
            return false;
        }

        try {
            $class = app('livewire.factory')->resolveComponentClass($name);
        } catch (ComponentNotFoundException) {
            return false;
        }

        foreach (self::allowedBaseClasses() as $baseClass) {
            if (is_a($class, $baseClass, true)) {
                return true;
            }
        }

        return false;
    }
}