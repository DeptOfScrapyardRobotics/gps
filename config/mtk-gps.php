<?php

/*
| How a MediaTek receiver is wired, and what boot sets. baud is the rate it comes up at, 9600 for most modules, which
| it also goes back to after standby or a full cold start. fix_interval_ms (100 to 10,000) and sentences (any of GGA,
| GLL, GSA, GSV, RMC, VTG, each sent once a fix) are set at boot when not null; null leaves the receiver as it is.
*/

return [
    'default_config' => 'uart',
    'configs' => [
        'uart' => [
            'driver' => 'none',
            'device' => '',
            'baud' => 9_600,
            'fix_pin' => ['enabled' => false, 'driver' => 'none', 'device' => '', 'pin' => 0],
            'fix_interval_ms' => null,
            'sentences' => null,
        ],
    ],
];
