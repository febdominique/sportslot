<?php

use App\Enums\DayType;
use App\Models\Field;
use App\Models\FieldPrice;
use App\Models\User;

test('customer cannot access admin field price routes', function () {
    $customer = User::factory()->customer()->create();
    $field = Field::factory()->create();

    $this->actingAs($customer)
        ->get(route('admin.fields.prices.index', $field))
        ->assertForbidden();

    $this->actingAs($customer)
        ->post(route('admin.fields.prices.store', $field), [])
        ->assertForbidden();
});

test('admin can add adjacent prices and different day_type prices without overlap error', function () {
    $admin = User::factory()->admin()->create();
    $field = Field::factory()->create();

    $this->actingAs($admin)
        ->post(route('admin.fields.prices.store', $field), [
            'day_type' => DayType::Weekday->value,
            'start_time' => '08:00',
            'end_time' => '17:00',
            'price' => 120000,
        ])
        ->assertRedirect(route('admin.fields.prices.index', $field))
        ->assertSessionHas('success');

    $this->actingAs($admin)
        ->post(route('admin.fields.prices.store', $field), [
            'day_type' => DayType::Weekday->value,
            'start_time' => '17:00',
            'end_time' => '22:00',
            'price' => 180000,
        ])
        ->assertRedirect(route('admin.fields.prices.index', $field))
        ->assertSessionHasNoErrors();

    $this->actingAs($admin)
        ->post(route('admin.fields.prices.store', $field), [
            'day_type' => DayType::Weekend->value,
            'start_time' => '08:00',
            'end_time' => '17:00',
            'price' => 150000,
        ])
        ->assertRedirect(route('admin.fields.prices.index', $field))
        ->assertSessionHasNoErrors();

    expect($field->prices()->count())->toBe(3);
});

test('overlapping price range on same field and day_type is rejected', function () {
    $admin = User::factory()->admin()->create();
    $field = Field::factory()->create();

    FieldPrice::factory()->for($field)->weekday()->create([
        'start_time' => '08:00:00',
        'end_time' => '17:00:00',
        'price' => 120000,
    ]);

    $response = $this->actingAs($admin)
        ->from(route('admin.fields.prices.index', $field))
        ->post(route('admin.fields.prices.store', $field), [
            'day_type' => DayType::Weekday->value,
            'start_time' => '16:00',
            'end_time' => '20:00',
            'price' => 180000,
        ]);

    $response->assertRedirect(route('admin.fields.prices.index', $field))
        ->assertSessionHasErrors('start_time');

    expect($field->prices()->count())->toBe(1);
});

test('field price form validates required fields, time order, and minimum price', function () {
    $admin = User::factory()->admin()->create();
    $field = Field::factory()->create();

    $this->actingAs($admin)
        ->from(route('admin.fields.prices.index', $field))
        ->post(route('admin.fields.prices.store', $field), [
            'day_type' => 'holiday',
            'start_time' => '18:00',
            'end_time' => '17:00',
            'price' => 500,
        ])
        ->assertRedirect(route('admin.fields.prices.index', $field))
        ->assertSessionHasErrors(['day_type', 'end_time', 'price']);
});

test('field price creation and update reject non-round hours', function () {
    $admin = User::factory()->admin()->create();
    $field = Field::factory()->create();
    $price = FieldPrice::factory()->for($field)->weekday()->create([
        'start_time' => '08:00:00',
        'end_time' => '12:00:00',
        'price' => 100000,
    ]);

    $this->actingAs($admin)
        ->from(route('admin.fields.prices.index', $field))
        ->post(route('admin.fields.prices.store', $field), [
            'day_type' => DayType::Weekday->value,
            'start_time' => '12:30',
            'end_time' => '15:45',
            'price' => 120000,
        ])
        ->assertRedirect(route('admin.fields.prices.index', $field))
        ->assertSessionHasErrors(['start_time', 'end_time']);

    $this->actingAs($admin)
        ->from(route('admin.fields.prices.index', $field))
        ->put(route('admin.fields.prices.update', [$field, $price]), [
            'day_type' => DayType::Weekday->value,
            'start_time' => '08:15:00',
            'end_time' => '12:00:10',
            'price' => 100000,
        ])
        ->assertRedirect(route('admin.fields.prices.index', $field))
        ->assertSessionHasErrors(['start_time', 'end_time']);
});

test('admin can update and delete field price while preventing update overlap', function () {
    $admin = User::factory()->admin()->create();
    $field = Field::factory()->create();

    $morning = FieldPrice::factory()->for($field)->weekday()->create([
        'start_time' => '08:00:00',
        'end_time' => '17:00:00',
        'price' => 120000,
    ]);

    $evening = FieldPrice::factory()->for($field)->weekday()->create([
        'start_time' => '17:00:00',
        'end_time' => '22:00:00',
        'price' => 180000,
    ]);

    $this->actingAs($admin)
        ->put(route('admin.fields.prices.update', [$field, $morning]), [
            'day_type' => DayType::Weekday->value,
            'start_time' => '08:00',
            'end_time' => '16:00',
            'price' => 115000,
        ])
        ->assertRedirect(route('admin.fields.prices.index', $field))
        ->assertSessionHasNoErrors();

    expect($morning->fresh()->price)->toBe(115000);

    $this->actingAs($admin)
        ->from(route('admin.fields.prices.index', $field))
        ->put(route('admin.fields.prices.update', [$field, $morning]), [
            'day_type' => DayType::Weekday->value,
            'start_time' => '08:00',
            'end_time' => '18:00',
            'price' => 115000,
        ])
        ->assertSessionHasErrors('start_time');

    $this->actingAs($admin)
        ->delete(route('admin.fields.prices.destroy', [$field, $evening]))
        ->assertRedirect(route('admin.fields.prices.index', $field))
        ->assertSessionHas('success');

    expect(FieldPrice::query()->whereKey($evening->id)->exists())->toBeFalse();
});
