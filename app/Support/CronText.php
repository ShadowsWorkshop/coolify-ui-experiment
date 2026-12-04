<?php

namespace App\Support;

use Carbon\Carbon;
use Cron\CronExpression;

/**
 * A schedule in plain words ("Every day at 00:00") and its next run, for the scheduled tasks list. Presets such as
 * "daily" are the ones of VALID_CRON_STRINGS. An expression it cannot put in words stays as it is.
 */
class CronText
{
    private const DAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

    public static function expression(string $frequency): string
    {
        return VALID_CRON_STRINGS[trim($frequency)] ?? trim($frequency);
    }

    public static function describe(string $frequency): string
    {
        $expression = self::expression($frequency);
        $parts = preg_split('/\s+/', $expression);
        if (count($parts) !== 5) {
            return $expression;
        }
        [$minute, $hour, $day, $month, $weekday] = $parts;
        $isNumber = fn (string $value) => ctype_digit($value);
        $time = fn () => sprintf('%02d:%02d', (int) $hour, (int) $minute);

        if ($expression === '* * * * *') {
            return 'Every minute';
        }
        if (preg_match('#^\*/(\d+)$#', $minute, $m) && $hour === '*' && $day === '*' && $month === '*' && $weekday === '*') {
            return "Every {$m[1]} minutes";
        }
        if ($isNumber($minute) && $hour === '*' && $day === '*' && $month === '*' && $weekday === '*') {
            return $minute === '0' ? 'Every hour' : sprintf('Every hour at :%02d', (int) $minute);
        }
        if ($isNumber($minute) && preg_match('#^\*/(\d+)$#', $hour, $m) && $day === '*' && $month === '*' && $weekday === '*') {
            return "Every {$m[1]} hours".($minute === '0' ? '' : sprintf(' at :%02d', (int) $minute));
        }
        if (! $isNumber($minute) || ! $isNumber($hour)) {
            return $expression;
        }
        if ($day === '*' && $month === '*' && $weekday === '*') {
            return 'Every day at '.$time();
        }
        if ($day === '*' && $month === '*' && $weekday === '1-5') {
            return 'Weekdays at '.$time();
        }
        if ($day === '*' && $month === '*' && $isNumber($weekday) && (int) $weekday <= 7) {
            return 'Every '.self::DAYS[(int) $weekday % 7].' at '.$time();
        }
        if ($isNumber($day) && $month === '*' && $weekday === '*') {
            return 'Every month on day '.$day.' at '.$time();
        }
        if ($isNumber($day) && $isNumber($month) && $weekday === '*' && (int) $month >= 1 && (int) $month <= 12) {
            return 'Every year on '.Carbon::create(2000, (int) $month, 1)->format('F').' '.$day.' at '.$time();
        }

        return $expression;
    }

    /** The next run in the timezone of the server, or null when the expression is not valid. */
    public static function nextRun(string $frequency, string $timezone): ?Carbon
    {
        try {
            $cron = new CronExpression(self::expression($frequency));

            return Carbon::instance($cron->getNextRunDate(Carbon::now($timezone)));
        } catch (\Throwable) {
            return null;
        }
    }

    /** The time until a run, short: "in 30 min", "in 5 h 29 min", or the day and time when it is more than a day away. */
    public static function until(Carbon $next): string
    {
        $minutes = (int) ceil(Carbon::now($next->getTimezone())->diffInSeconds($next, false) / 60);
        if ($minutes < 1) {
            return 'now';
        }
        if ($minutes < 60) {
            return "in {$minutes} min";
        }
        if ($minutes < 24 * 60) {
            $hours = intdiv($minutes, 60);
            $rest = $minutes % 60;

            return "in {$hours} h".($rest ? " {$rest} min" : '');
        }

        return $next->format('D j M, H:i');
    }
}
