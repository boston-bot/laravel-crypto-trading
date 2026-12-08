<?php

namespace Tests\Support;

/** Invented HTML wrapper and report values; never an archived native response. */
final class CpiReleaseFixture
{
    public static function html(string $weekday = 'Wednesday', string $date = 'February 12, 2025', string $period = 'JANUARY 2025', string $sentence = 'increased 0.5 percent on a seasonally adjusted basis in January'): string
    {
        return '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>SYNTHETIC CPI test</title></head><body>'
            .'<p>SYNTHETIC parser fixture, not source evidence.</p><pre>Transmission of material in this release is embargoed until '
            .'8:30 a.m. (ET) '.$weekday.', '.$date.' USDL-25-0174 '
            .'Technical information: Fixture only. CONSUMER PRICE INDEX - '.$period.' '
            .'The Consumer Price Index for All Urban Consumers (CPI-U) '.$sentence.', after rising 9.9 percent in the preceding month. '
            .'SYNTHETIC prior figures and yearly values must never become the current headline.'
            .'</pre><table><tr><td>All items</td><td>999.999</td></tr></table></body></html>';
    }
}
