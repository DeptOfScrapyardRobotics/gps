<?php

use DeptOfScrapyardRobotics\Sensors\GPS\Enums\Constellation;
use DeptOfScrapyardRobotics\Sensors\GPS\Enums\FixQuality;
use DeptOfScrapyardRobotics\Sensors\GPS\Enums\FixType;
use DeptOfScrapyardRobotics\Sensors\GPS\Enums\PositioningMode;
use DeptOfScrapyardRobotics\Sensors\GPS\Enums\SelectionMode;
use DeptOfScrapyardRobotics\Sensors\GPS\Enums\Talker;
use DeptOfScrapyardRobotics\Sensors\GPS\GPSException;
use DeptOfScrapyardRobotics\Sensors\GPS\NmeaSentence;
use DeptOfScrapyardRobotics\Sensors\GPS\Sentences\GGA;
use DeptOfScrapyardRobotics\Sensors\GPS\Sentences\GLL;
use DeptOfScrapyardRobotics\Sensors\GPS\Sentences\GSA;
use DeptOfScrapyardRobotics\Sensors\GPS\Sentences\GSV;
use DeptOfScrapyardRobotics\Sensors\GPS\Sentences\RMC;
use DeptOfScrapyardRobotics\Sensors\GPS\Sentences\VTG;
use DeptOfScrapyardRobotics\Sensors\GPS\Sentences\ZDA;

/** A sentence built from fields, checksum included, read as $class. */
function sentence(string $class, string $address, array $fields): object
{
    return $class::fromSentence(NmeaSentence::frame(NmeaSentence::compose($address, $fields)));
}

it('reads a GGA with a fix: degrees and minutes become degrees, south and west negative', function () {
    $gga = sentence(GGA::class, 'GPGGA', ['092750.000', '5321.6802', 'N', '00630.3372', 'W', '1', '08', '1.03', '61.7', 'M', '55.2', 'M', '', '']);

    expect($gga->talker)->toBe(Talker::GPS)
        ->and($gga->time->format())->toBe('09:27:50.000')
        ->and($gga->latitude)->toEqualWithDelta(53 + 21.6802 / 60, 1e-12)
        ->and($gga->longitude)->toEqualWithDelta(-(6 + 30.3372 / 60), 1e-12)
        ->and($gga->quality)->toBe(FixQuality::GPS)
        ->and($gga->satellites_used)->toBe(8)
        ->and($gga->hdop)->toBe(1.03)
        ->and($gga->altitude_m)->toBe(61.7)
        ->and($gga->geoid_separation_m)->toBe(55.2)
        ->and($gga->dgps_age_s)->toBeNull();
});

it('reads a GGA with no fix as empty fields, not zeros', function () {
    $gga = sentence(GGA::class, 'GPGGA', ['', '', '', '', '', '0', '0', '', '', 'M', '', 'M', '', '']);

    expect($gga->time)->toBeNull()
        ->and($gga->latitude)->toBeNull()
        ->and($gga->quality)->toBe(FixQuality::NO_FIX)
        ->and($gga->quality->hasFix())->toBeFalse()
        ->and($gga->altitude_m)->toBeNull();
});

it('reads an RMC with its date, a westerly variation and the NMEA 2.3 mode', function () {
    $rmc = sentence(RMC::class, 'GPRMC', ['225446.33', 'A', '4916.45', 'N', '12311.12', 'W', '000.5', '054.7', '191194', '020.3', 'W', 'D']);

    expect($rmc->valid)->toBeTrue()
        ->and($rmc->date->format())->toBe('2094-11-19')
        ->and($rmc->speed_knots)->toBe(0.5)
        ->and($rmc->course_degrees)->toBe(54.7)
        ->and($rmc->magnetic_variation_degrees)->toBe(-20.3)
        ->and($rmc->mode)->toBe(PositioningMode::DIFFERENTIAL)
        ->and($rmc->navigation_status)->toBeNull();
});

it('reads an RMC from before NMEA 2.3, which has no mode', function () {
    $rmc = sentence(RMC::class, 'GPRMC', ['120000', 'V', '', '', '', '', '', '', '151226', '', '']);

    expect($rmc->valid)->toBeFalse()
        ->and($rmc->mode)->toBeNull()
        ->and($rmc->date->format())->toBe('2026-12-15');
});

it('reads a GSA: its satellites, its DOP, and from NMEA 4.11 its system', function () {
    $two = NmeaSentence::frame('$GNGSA,A,3,80,71,73,79,69,,,,,,,,1.83,1.09,1.47*17');
    $gsa = GSA::fromSentence($two);
    $galileo = sentence(GSA::class, 'GNGSA', ['A', '3', '05', '09', '', '', '', '', '', '', '', '', '', '', '1.9', '1.1', '1.5', '3']);

    expect($gsa->selection)->toBe(SelectionMode::AUTOMATIC)
        ->and($gsa->fix_type)->toBe(FixType::FIX_3D)
        ->and($gsa->satellite_ids)->toBe([80, 71, 73, 79, 69])
        ->and([$gsa->pdop, $gsa->hdop, $gsa->vdop])->toBe([1.83, 1.09, 1.47])
        ->and($gsa->constellationOf(80))->toBe(Constellation::GLONASS)
        ->and($galileo->system)->toBe(Constellation::GALILEO)
        ->and($galileo->constellationOf(5))->toBe(Constellation::GALILEO);
});

it('reads a GSV part: satellites four at a time, the empty slots skipped, and a cut-short last satellite', function () {
    $full = sentence(GSV::class, 'GPGSV', ['3', '1', '11', '03', '03', '111', '00', '04', '15', '270', '00', '06', '01', '010', '00', '13', '06', '292', '00']);
    $last = sentence(GSV::class, 'GPGSV', ['3', '3', '11', '22', '42', '067', '42', '24', '14', '311', '43', '27', '05', '244', '00', '', '', '', '']);
    $short = sentence(GSV::class, 'GPGSV', ['1', '1', '01', '46', '30', '200']);

    expect($full->sentences)->toBe(3)
        ->and($full->number)->toBe(1)
        ->and($full->in_view)->toBe(11)
        ->and(array_map(fn ($satellite) => $satellite->id, $full->satellites))->toBe([3, 4, 6, 13])
        ->and($full->satellites[1]->azimuth_degrees)->toBe(270)
        ->and($full->satellites[0]->constellation)->toBe(Constellation::GPS)
        ->and($full->last())->toBeFalse()
        ->and($last->satellites)->toHaveCount(3)
        ->and($last->last())->toBeTrue()
        ->and($short->satellites[0]->constellation)->toBe(Constellation::SBAS)
        ->and($short->satellites[0]->snr_db)->toBeNull();
});

it('reads the signal ID NMEA 4.10 put after a GSV\'s satellites', function () {
    $gsv = sentence(GSV::class, 'GLGSV', ['1', '1', '02', '65', '40', '120', '33', '72', '22', '300', '28', '1']);

    expect($gsv->signal_id)->toBe(1)
        ->and($gsv->satellites)->toHaveCount(2)
        ->and($gsv->satellites[0]->constellation)->toBe(Constellation::GLONASS)
        ->and($gsv->satellites[1]->signal_id)->toBe(1);
});

it('reads both forms of VTG', function () {
    $new = NmeaSentence::frame('$GPVTG,220.86,T,,M,2.550,N,4.724,K,A*34');
    $vtg = VTG::fromSentence($new);
    $old = sentence(VTG::class, 'GPVTG', ['054.7', '034.4', '005.5', '010.2']);

    expect([$vtg->course_true_degrees, $vtg->course_magnetic_degrees, $vtg->speed_knots, $vtg->speed_kmh])->toBe([220.86, null, 2.55, 4.724])
        ->and($vtg->mode)->toBe(PositioningMode::AUTONOMOUS)
        ->and([$old->course_true_degrees, $old->course_magnetic_degrees, $old->speed_knots, $old->speed_kmh])->toBe([54.7, 34.4, 5.5, 10.2])
        ->and($old->mode)->toBeNull();
});

it('reads a GLL and a ZDA', function () {
    $gll = sentence(GLL::class, 'GPGLL', ['4916.45', 'N', '12311.12', 'W', '225444', 'A', 'A']);
    $zda = ZDA::fromSentence(NmeaSentence::frame('$GPZDA,160012.71,11,03,2004,-1,00*7D'));

    expect($gll->valid)->toBeTrue()
        ->and($gll->latitude)->toEqualWithDelta(49 + 16.45 / 60, 1e-12)
        ->and($gll->time->format())->toBe('22:54:44.000')
        ->and($zda->date->format())->toBe('2004-03-11')
        ->and($zda->time->second)->toBe(12.71)
        ->and([$zda->zone_hours, $zda->zone_minutes])->toBe([-1, 0]);
});

it('drops a sentence whose fields do not read, rather than read it half right', function (string $class, string $address, array $fields) {
    expect(fn () => sentence($class, $address, $fields))->toThrow(GPSException::class);
})->with([
    'minutes past 60' => [GGA::class, 'GPGGA', ['120000', '4061.0000', 'N', '07400.0000', 'W', '1', '05', '1.0', '1.0', 'M', '1.0', 'M', '', '']],
    'a hemisphere that is not one' => [GLL::class, 'GPGLL', ['4916.45', 'X', '12311.12', 'W', '225444', 'A', 'A']],
    'a quality past 8' => [GGA::class, 'GPGGA', ['120000', '', '', '', '', '9', '0', '', '', 'M', '', 'M', '', '']],
    'hour 24' => [RMC::class, 'GPRMC', ['240000', 'A', '', '', '', '', '', '', '151226', '', '']],
    'the 31st of November' => [RMC::class, 'GPRMC', ['120000', 'A', '', '', '', '', '', '', '311126', '', '']],
    'a GSA cut short' => [GSA::class, 'GPGSA', ['A', '3', '04']],
    'a GSV part past its count' => [GSV::class, 'GPGSV', ['2', '3', '05']],
]);
