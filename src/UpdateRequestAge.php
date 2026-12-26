<?php

namespace eiriksm\CosyComposer;

class UpdateRequestAge
{
    /**
     * Whether something open since $open_since is older than $maximum_age.
     *
     * @param string $maximum_age
     *   A positive number followed by d (days), w (weeks) or m (months), as
     *   returned by Config::getMaximumUpdateRequestAge().
     */
    public static function isOlderThan(\DateTimeImmutable $open_since, string $maximum_age, \DateTimeImmutable $now) : bool
    {
        if (!preg_match('/^([1-9][0-9]*)([dwm])$/', $maximum_age, $matches)) {
            return false;
        }
        $units = [
            'd' => 'D',
            'w' => 'W',
            'm' => 'M',
        ];
        $interval = new \DateInterval(sprintf('P%d%s', $matches[1], $units[$matches[2]]));
        return $open_since->add($interval) <= $now;
    }
}
