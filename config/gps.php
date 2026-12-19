<?php

/*
| How any NMEA receiver is wired. device is the port: /dev/serial0 on a Pi, the bridge's serial number or index on an
| FT232H. baud is the rate it talks at. fix_pin is read only when enabled.
*/

return [
    'default_config' => 'uart',
    'configs' => [
        'uart' => [
            'driver' => 'none',
            'device' => '',
            'baud' => 9_600,
            'fix_pin' => ['enabled' => false, 'driver' => 'none', 'device' => '', 'pin' => 0],
        ],
    ],
];
