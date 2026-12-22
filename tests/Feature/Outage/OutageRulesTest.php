<?php

declare(strict_types=1);

namespace Tests\Feature\Outage;

use App\Data\OutageData;
use App\Data\OutageUpdateData;
use App\Enums\DurationType;
use App\Support\OutageRules;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class OutageRulesTest extends TestCase
{
    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('validPayloads')]
    public function test_valid_payloads_pass(array $payload): void
    {
        $validator = Validator::make($payload, OutageRules::rules(), OutageRules::messages());

        $this->assertTrue($validator->passes(), (string) $validator->errors()->toJson());
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function validPayloads(): array
    {
        $base = [
            'lat' => -34.6037,
            'lng' => -58.3816,
            'radius_km' => 5,
            'duration_type' => 'fixed',
            'hours' => 6,
        ];

        return [
            'minimums' => [[
                'lat' => -90,
                'lng' => -180,
                'radius_km' => 0.5,
                'duration_type' => 'fixed',
                'hours' => 1,
            ]],
            'maximums' => [[
                'lat' => 90,
                'lng' => 180,
                'radius_km' => 25,
                'duration_type' => 'fixed',
                'hours' => 72,
            ]],
            'until_closed without hours' => [[
                ...$base,
                'duration_type' => 'until_closed',
                'hours' => null,
            ]],
            'description at the limit' => [[
                ...$base,
                'description' => str_repeat('a', OutageRules::MAX_DESCRIPTION),
            ]],
            'without optional fields' => [$base],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('invalidPayloads')]
    public function test_invalid_payloads_fail_on_the_expected_field(array $payload, string $field): void
    {
        $validator = Validator::make($payload, OutageRules::rules(), OutageRules::messages());

        $this->assertTrue($validator->fails());
        $this->assertArrayHasKey($field, $validator->errors()->toArray());
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidPayloads(): array
    {
        $base = [
            'lat' => -34.6037,
            'lng' => -58.3816,
            'radius_km' => 5,
            'duration_type' => 'fixed',
            'hours' => 6,
        ];

        return [
            'radius below minimum' => [[...$base, 'radius_km' => 0.4], 'radius_km'],
            'radius above maximum' => [[...$base, 'radius_km' => 25.1], 'radius_km'],
            'hours at zero' => [[...$base, 'hours' => 0], 'hours'],
            'hours above maximum' => [[...$base, 'hours' => 73], 'hours'],
            'fixed without hours' => [[...$base, 'hours' => null], 'hours'],
            'latitude above range' => [[...$base, 'lat' => 91], 'lat'],
            'longitude below range' => [[...$base, 'lng' => -181], 'lng'],
            'description too long' => [[...$base, 'description' => str_repeat('a', OutageRules::MAX_DESCRIPTION + 1)], 'description'],
            'invalid duration type' => [[...$base, 'duration_type' => 'forever'], 'duration_type'],
        ];
    }

    #[DataProvider('radiusCases')]
    public function test_is_valid_radius_km_is_inclusive(float $radiusKm, bool $expected): void
    {
        $this->assertSame($expected, OutageRules::isValidRadiusKm($radiusKm));
    }

    /**
     * @return array<string, array{float, bool}>
     */
    public static function radiusCases(): array
    {
        return [
            'minimum' => [0.5, true],
            'maximum' => [25.0, true],
            'inside' => [10.0, true],
            'below' => [0.4, false],
            'above' => [25.1, false],
        ];
    }

    public function test_update_rules_have_no_coordinates_and_a_signed_hours_range(): void
    {
        $rules = OutageRules::updateRules();

        $this->assertArrayNotHasKey('lat', $rules);
        $this->assertArrayNotHasKey('lng', $rules);
        $this->assertContains('required_if:duration_type,fixed', $rules['hours']);
        $this->assertContains('between:-72,72', $rules['hours']);
        $this->assertNotContains('between:1,72', $rules['hours']);
    }

    public function test_update_rules_accept_signed_hours(): void
    {
        $validator = Validator::make([
            'radius_km' => 5,
            'duration_type' => 'fixed',
            'hours' => -2,
        ], OutageRules::updateRules(), OutageRules::messages());

        $this->assertTrue($validator->passes(), (string) $validator->errors()->toJson());
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('updateHoursBoundaries')]
    public function test_update_rules_bound_hours_on_both_sides(array $payload, bool $passes): void
    {
        $validator = Validator::make($payload, OutageRules::updateRules(), OutageRules::messages());

        $this->assertSame($passes, $validator->passes(), (string) $validator->errors()->toJson());

        if (! $passes) {
            $this->assertArrayHasKey('hours', $validator->errors()->toArray());
        }
    }

    /**
     * The floor and the ceiling against the stored row are the Action's job;
     * this only pins the syntactic range of the signed delta.
     *
     * @return array<string, array{array<string, mixed>, bool}>
     */
    public static function updateHoursBoundaries(): array
    {
        $base = ['radius_km' => 5, 'duration_type' => 'fixed'];

        return [
            'lower bound' => [[...$base, 'hours' => -72], true],
            'upper bound' => [[...$base, 'hours' => 72], true],
            'below the lower bound' => [[...$base, 'hours' => -73], false],
            'above the upper bound' => [[...$base, 'hours' => 73], false],
        ];
    }

    public function test_outage_data_converts_radius_to_meters(): void
    {
        $minimum = OutageData::fromArray([
            'lat' => -34.6037,
            'lng' => -58.3816,
            'radius_km' => 0.5,
            'duration_type' => 'fixed',
            'hours' => 2,
        ]);
        $maximum = OutageData::fromArray([
            'lat' => 0,
            'lng' => 0,
            'radius_km' => 25,
            'duration_type' => 'fixed',
            'hours' => 2,
        ]);

        $this->assertSame(500, $minimum->radiusMeters());
        $this->assertSame(25000, $maximum->radiusMeters());
        $this->assertSame(2500, OutageData::metersFromKilometers(2.5));
    }

    public function test_outage_data_normalizes_empty_description_to_null(): void
    {
        $data = OutageData::fromArray([
            'lat' => 0,
            'lng' => 0,
            'radius_km' => 1,
            'duration_type' => 'fixed',
            'hours' => 1,
            'description' => '',
        ]);

        $this->assertNull($data->description);
    }

    public function test_outage_data_ignores_extra_keys_and_accepts_an_enum(): void
    {
        $data = OutageData::fromArray([
            'lat' => 0,
            'lng' => 0,
            'radius_km' => 1,
            'duration_type' => DurationType::UntilClosed,
            'hours' => null,
            'description' => 'Corte programado',
            'user_id' => 7,
            'status' => 'active',
            'expires_at' => '2099-01-01 00:00:00',
        ]);

        $this->assertSame(DurationType::UntilClosed, $data->durationType);
        $this->assertNull($data->hours);
        $this->assertSame('Corte programado', $data->description);
    }

    public function test_expires_at_for_a_fixed_duration_adds_the_hours(): void
    {
        $createdAt = CarbonImmutable::parse('2026-12-21 10:00:00');
        $data = OutageData::fromArray([
            'lat' => 0,
            'lng' => 0,
            'radius_km' => 1,
            'duration_type' => 'fixed',
            'hours' => 6,
        ]);

        $this->assertTrue($createdAt->addHours(6)->equalTo($data->expiresAt($createdAt)));
    }

    public function test_expires_at_for_until_closed_adds_seventy_two_hours(): void
    {
        $createdAt = CarbonImmutable::parse('2026-12-21 10:00:00');
        $data = OutageData::fromArray([
            'lat' => 0,
            'lng' => 0,
            'radius_km' => 1,
            'duration_type' => 'until_closed',
            'hours' => null,
        ]);

        $this->assertTrue($createdAt->addHours(72)->equalTo($data->expiresAt($createdAt)));
    }

    public function test_expires_at_throws_when_a_fixed_duration_has_no_hours(): void
    {
        $data = new OutageData(0.0, 0.0, 1.0, DurationType::Fixed, null, null);

        $this->expectException(InvalidArgumentException::class);

        $data->expiresAt(CarbonImmutable::now());
    }

    public function test_outage_update_data_keeps_signed_hours_and_converts_radius(): void
    {
        $data = OutageUpdateData::fromArray([
            'radius_km' => 2.5,
            'duration_type' => 'fixed',
            'hours' => -3,
            'description' => '',
        ]);

        $this->assertSame(-3, $data->hours);
        $this->assertSame(2500, $data->radiusMeters());
        $this->assertNull($data->description);
    }
}
