<?php

namespace App\Http\Controllers;

use DateTimeZone;
use Illuminate\Http\Request;

abstract class Controller
{
    protected function timezone(Request $request): string
    {
        $identifiers = DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC);
        $candidates = [$request->header('X-PixelStats-Timezone'), $request->header('X-Strataz-Timezone'), $request->query('timezone'), $request->session()->get('pixelstats.timezone'), $request->session()->get('strataz.timezone')];

        foreach ($candidates as $timezone) {
            if (is_string($timezone) && in_array($timezone, $identifiers, true)) {
                return $timezone;
            }
        }

        return 'UTC';
    }
}
