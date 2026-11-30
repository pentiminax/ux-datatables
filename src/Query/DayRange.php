<?php

declare(strict_types=1);

namespace Pentiminax\UX\DataTables\Query;

use Doctrine\ORM\QueryBuilder;

/**
 * Compares a date/time field by whole day, so a datetime column matches a date typed without a time.
 */
final class DayRange
{
    private const DATE_ONLY_TYPES = ['date', 'date_immutable'];

    public static function appliesTo(string $doctrineType): bool
    {
        return !\in_array($doctrineType, self::DATE_ONLY_TYPES, true);
    }

    /**
     * @param string                               $operator One of <, >, <=, >=; anything else matches the days from $start to $end
     * @param \Closure(\DateTimeImmutable): string $bind     Binds a bound value and returns its placeholder
     */
    public static function predicate(string $field, string $operator, \DateTimeImmutable $start, \DateTimeImmutable $end, \Closure $bind): string
    {
        return match ($operator) {
            '<'     => \sprintf('%s < %s', $field, $bind($start)),
            '>'     => \sprintf('%s >= %s', $field, $bind($end)),
            '<='    => \sprintf('%s < %s', $field, $bind($end)),
            '>='    => \sprintf('%s >= %s', $field, $bind($start)),
            default => \sprintf('(%s >= %s AND %s < %s)', $field, $bind($start), $field, $bind($end)),
        };
    }

    /**
     * Binder for {@see self::predicate()} that names the start bound $paramName and the end bound "<name>_end".
     *
     * @return \Closure(\DateTimeImmutable): string
     */
    public static function binder(QueryBuilder $qb, string $type, string $paramName, \DateTimeImmutable $start): \Closure
    {
        return static function (\DateTimeImmutable $day) use ($qb, $type, $paramName, $start): string {
            $name = $day === $start ? $paramName : $paramName.'_end';
            $qb->setParameter($name, $day, $type);

            return ':'.$name;
        };
    }

    /**
     * @return array{0: \DateTimeImmutable, 1: \DateTimeImmutable} Start of the day and start of the next one
     */
    public static function bounds(\DateTimeImmutable $value): array
    {
        $start = $value->setTime(0, 0);

        return [$start, $start->modify('+1 day')];
    }
}
