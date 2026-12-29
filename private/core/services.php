<?php

class AppServices {
    private static $services = [];

    public static function set(string $name, object $service): void {
        self::$services[$name] = $service;
    }

    public static function get(string $name): ?object {
        return self::$services[$name] ?? null;
    }
}
