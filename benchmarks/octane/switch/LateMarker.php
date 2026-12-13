<?php

namespace Bench;

final class LateMarker
{
    public static function id(): string
    {
        return '@RELEASE@';
    }
}
