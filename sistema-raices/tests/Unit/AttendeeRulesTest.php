<?php

namespace Tests\Unit;

use App\Support\Quotes\AttendeeRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class AttendeeRulesTest extends TestCase
{
    #[DataProvider('eventTypesWithSplitCounts')]
    public function test_only_the_four_split_events_use_adult_and_child_counts(string $eventType): void
    {
        $this->assertTrue(AttendeeRules::usesAdultChildDistribution($eventType));
    }

    public static function eventTypesWithSplitCounts(): array
    {
        return [
            'baby shower' => ['Baby Shower'],
            'children party' => ['Fiesta Infantil'],
            'school graduation' => ['Graduación colegio inicial/primaria'],
            'family gathering' => ['Reunión familiar'],
        ];
    }

    #[DataProvider('eventTypesWithGeneralCounts')]
    public function test_other_events_use_a_single_person_count(string $eventType): void
    {
        $this->assertFalse(AttendeeRules::usesAdultChildDistribution($eventType));
    }

    public static function eventTypesWithGeneralCounts(): array
    {
        return [
            'wedding' => ['Matrimonio'],
            'corporate event' => ['Evento corporativo'],
            'birthday' => ['Cumpleaños'],
            'unknown event' => ['Otro evento'],
            'missing event' => [''],
        ];
    }
}
