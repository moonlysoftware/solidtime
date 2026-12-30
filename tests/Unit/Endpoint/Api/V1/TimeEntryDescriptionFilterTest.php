<?php

declare(strict_types=1);

namespace Tests\Unit\Endpoint\Api\V1;

use App\Models\Member;
use App\Models\TimeEntry;
use Laravel\Passport\Passport;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The filter `description_contains` of the time entry endpoints that reports use
 */
class TimeEntryDescriptionFilterTest extends ApiEndpointTestAbstract
{
    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function searchProvider(): array
    {
        return [
            'part of a word, in any case' => ['MEETING', ['Meeting with sales', 'Teammeeting']],
            'several words' => ['with sales', ['Meeting with sales']],
            'surrounding spaces are ignored' => ['  Teammeeting ', ['Teammeeting']],
            'accents, in any case' => ['CAFÉ', ['Lunch in café']],
            'percent sign is plain text' => ['100%', ['100% done']],
            'underscore is plain text' => ['a_b', ['Rename a_b']],
            'backslash is plain text' => ['C:\\temp', ['Clean C:\\temp']],
            'no results' => ['nothing has this', []],
        ];
    }

    /**
     * @param  list<string>  $expected
     */
    #[DataProvider('searchProvider')]
    public function test_index_endpoint_only_returns_time_entries_with_the_text_in_the_description(string $text, array $expected): void
    {
        // Arrange
        $data = $this->createUserWithPermission(['time-entries:view:all']);
        foreach (['Meeting with sales', 'Teammeeting', 'Lunch in café', '100% done', '1000 done', 'Rename a_b', 'Rename axb', 'Clean C:\\temp', ''] as $description) {
            TimeEntry::factory()->forOrganization($data->organization)->forMember($data->member)->create(['description' => $description]);
        }
        Passport::actingAs($data->user);

        // Act
        $response = $this->getJson(route('api.v1.time-entries.index', [
            $data->organization->getKey(),
            'description_contains' => $text,
        ]));

        // Assert
        $response->assertOk()->assertJsonPath('meta.total', count($expected));
        $this->assertEqualsCanonicalizing($expected, array_column($response->json('data'), 'description'));
    }

    public function test_an_empty_text_is_no_filter_and_a_text_that_is_too_long_fails(): void
    {
        // Arrange
        $data = $this->createUserWithPermission(['time-entries:view:all']);
        TimeEntry::factory()->forOrganization($data->organization)->forMember($data->member)->create();
        Passport::actingAs($data->user);
        $url = fn (string $text): string => route('api.v1.time-entries.index', [$data->organization->getKey(), 'description_contains' => $text]);

        // Act
        $responseEmpty = $this->getJson($url(''));
        $responseTooLong = $this->getJson($url(str_repeat('a', 256)));

        // Assert
        $responseEmpty->assertOk()->assertJsonPath('meta.total', 1);
        $responseTooLong->assertUnprocessable()->assertJsonValidationErrors(['description_contains']);
    }

    public function test_totals_combine_the_text_with_other_filters_and_the_period(): void
    {
        // Arrange
        $data = $this->createUserWithPermission(['time-entries:view:all']);
        $create = fn (Member $member, string $description, int $daysAgo, int $seconds) => TimeEntry::factory()
            ->forOrganization($data->organization)->forMember($member)
            ->startWithDuration(now()->subDays($daysAgo), $seconds)
            ->create(['description' => $description]);
        $create($data->member, 'Meeting', 1, 100);
        $create($data->ownerMember, 'Meeting', 1, 20);
        $create($data->member, 'Meeting', 10, 3);
        $create($data->member, 'Development', 1, 1000);
        Passport::actingAs($data->user);
        $seconds = fn (array $query): int => $this->getJson(route('api.v1.time-entries.aggregate', [
            $data->organization->getKey(),
            'description_contains' => 'meeting',
            ...$query,
        ]))->assertOk()->json('data.seconds');
        $start = now()->subDays(5)->toIso8601ZuluString();

        // Assert
        $this->assertSame(123, $seconds([]));
        $this->assertSame(120, $seconds(['start' => $start]));
        $this->assertSame(100, $seconds(['start' => $start, 'member_ids' => [$data->member->getKey()]]));
        $this->assertSame(120, $seconds(['start' => $start, 'group' => 'tag', 'sub_group' => 'client']));
        $this->assertSame(120, $seconds(['start' => $start, 'group' => 'description', 'sub_group' => 'project']));
    }

    public function test_a_search_does_not_show_time_entries_of_other_members_without_permission(): void
    {
        // Arrange
        $data = $this->createUserWithPermission(['time-entries:view:own']);
        TimeEntry::factory()->forOrganization($data->organization)->forMember($data->ownerMember)->create(['description' => 'Meeting']);
        Passport::actingAs($data->user);

        // Act
        $responseAll = $this->getJson(route('api.v1.time-entries.index', [$data->organization->getKey(), 'description_contains' => 'Meeting']));
        $responseOwn = $this->getJson(route('api.v1.time-entries.index', [
            $data->organization->getKey(),
            'description_contains' => 'Meeting',
            'member_id' => $data->member->getKey(),
        ]));

        // Assert
        $responseAll->assertForbidden();
        $responseOwn->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_exports_only_contain_time_entries_with_the_text(): void
    {
        // Arrange
        $data = $this->createUserWithPermission(['time-entries:view:all']);
        foreach (['Meeting with sales', 'Development'] as $description) {
            TimeEntry::factory()->forOrganization($data->organization)->forMember($data->member)
                ->startWithDuration(now()->subHours(2), 100)->create(['description' => $description]);
        }
        $this->actAsOrganizationWithSubscription();
        Passport::actingAs($data->user);
        $query = [
            $data->organization->getKey(),
            'format' => 'pdf',
            'debug' => 'true',
            'start' => now()->subDay()->toIso8601ZuluString(),
            'end' => now()->toIso8601ZuluString(),
            'description_contains' => 'meeting',
        ];

        // Act
        $responseIndex = $this->getJson(route('api.v1.time-entries.index-export', $query));
        $responseAggregate = $this->getJson(route('api.v1.time-entries.aggregate-export', [
            ...$query,
            'group' => 'description',
            'sub_group' => 'project',
            'history_group' => 'day',
        ]));

        // Assert
        foreach ([$responseIndex, $responseAggregate] as $response) {
            $response->assertOk();
            $this->assertStringContainsString('Meeting with sales', $response->json('html'));
            $this->assertStringNotContainsString('Development', $response->json('html'));
        }
    }
}
