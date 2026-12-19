<?php

use DeptOfScrapyardRobotics\Sensors\GPS\Enums\LineFault;
use DeptOfScrapyardRobotics\Sensors\GPS\Enums\SentenceType;
use DeptOfScrapyardRobotics\Sensors\GPS\Enums\Talker;
use DeptOfScrapyardRobotics\Sensors\GPS\GPSException;
use DeptOfScrapyardRobotics\Sensors\GPS\NmeaSentence;

function faultOf(string $line): ?LineFault
{
    try {
        NmeaSentence::frame($line);

        return null;
    } catch (GPSException $e) {
        return $e->fault;
    }
}

it('frames the example sentences gpsd prints, checksums and all', function (string $line, string $address, int $fields) {
    $sentence = NmeaSentence::frame($line."\r\n");

    expect($sentence->address)->toBe($address)
        ->and($sentence->fields)->toHaveCount($fields)
        ->and($sentence->line())->toBe($line);
})->with([
    'VTG' => ['$GPVTG,220.86,T,,M,2.550,N,4.724,K,A*34', 'GPVTG', 9],
    'GSA, two systems' => ['$GNGSA,A,3,80,71,73,79,69,,,,,,,,1.83,1.09,1.47*17', 'GNGSA', 17],
    'ZDA' => ['$GPZDA,160012.71,11,03,2004,-1,00*7D', 'GPZDA', 6],
    'MediaTek ack' => ['$PMTK001,604,3*32', 'PMTK001', 2],
    'MediaTek start-up' => ['$PMTK011,MTKGPS*08', 'PMTK011', 1],
]);

it('composes what MediaTek\'s reference prints for its commands', function (string $address, array $fields, string $line) {
    expect(NmeaSentence::compose($address, $fields))->toBe($line."\r\n");
})->with([
    ['PMTK605', [], '$PMTK605*31'],
    ['PMTK220', [1000], '$PMTK220,1000*1F'],
    ['PMTK314', [1, 1, 1, 1, 1, 5, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0], '$PMTK314,1,1,1,1,1,5,0,0,0,0,0,0,0,0,0,0,0,0,0*2C'],
    ['PMTK314', [-1], '$PMTK314,-1*04'],
    ['PMTK251', [38400], '$PMTK251,38400*27'],
    ['PMTK161', [0], '$PMTK161,0*28'],
    ['PMTK225', [2, 3000, 12000, 18000, 72000], '$PMTK225,2,3000,12000,18000,72000*15'],
]);

it('reads the talker and type of a standard sentence, and the maker\'s type of a proprietary one', function () {
    $standard = NmeaSentence::frame('$GNGSA,A,3,80,71,73,79,69,,,,,,,,1.83,1.09,1.47*17');
    $proprietary = NmeaSentence::frame('$PMTK001,604,3*32');

    expect($standard->talker())->toBe(Talker::COMBINED)
        ->and($standard->sentenceType())->toBe(SentenceType::GSA)
        ->and($standard->isProprietary())->toBeFalse()
        ->and($proprietary->isProprietary())->toBeTrue()
        ->and($proprietary->type())->toBe('MTK001')
        ->and($proprietary->talker())->toBeNull()
        ->and($proprietary->field(0))->toBe('604')
        ->and($proprietary->field(9))->toBe('');
});

it('reads a sentence after noise, as when a port opens mid-line or a receiver wakes', function () {
    expect(NmeaSentence::frame("\xF8\x00,4.7*1\$GPVTG,220.86,T,,M,2.550,N,4.724,K,A*34")->address)->toBe('GPVTG');
});

it('takes a checksum in lower case hex, as some receivers send it', function () {
    expect(NmeaSentence::frame('$GPZDA,160012.71,11,03,2004,-1,00*7d')->address)->toBe('GPZDA');
});

it('says why a line is not a sentence', function (string $line, LineFault $fault) {
    expect(faultOf($line))->toBe($fault);
})->with([
    'no start' => ['GPVTG,220.86,T,,M,2.550,N,4.724,K,A*34', LineFault::NO_START],
    'no checksum' => ['$GPVTG,220.86,T,,M,2.550,N,4.724,K,A', LineFault::NO_CHECKSUM],
    'a checksum cut short' => ['$GPVTG,220.86,T,,M,2.550,N,4.724,K,A*3', LineFault::NO_CHECKSUM],
    'a bit flipped' => ['$GPVTG,220.86,T,,M,2.550,N,4.725,K,A*34', LineFault::BAD_CHECKSUM],
    'no address' => [NmeaSentence::compose('', ['1']), LineFault::BAD_ADDRESS],
    'past 255 bytes' => [NmeaSentence::compose('GPTXT', [str_repeat('x', 250)]), LineFault::TOO_LONG],
]);
