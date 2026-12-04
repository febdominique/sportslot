<?php

use App\Enums\SportType;
use App\Models\Booking;
use App\Models\Field;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

test('guest and customer cannot access admin field routes', function () {
    $customer = User::factory()->customer()->create();
    $field = Field::factory()->create();

    $this->get(route('admin.fields.index'))->assertRedirect(route('login', absolute: false));
    $this->post(route('admin.fields.store'))->assertRedirect(route('login', absolute: false));

    $this->actingAs($customer)->get(route('admin.fields.index'))->assertForbidden();
    $this->actingAs($customer)->get(route('admin.fields.create'))->assertForbidden();
    $this->actingAs($customer)->post(route('admin.fields.store'), [])->assertForbidden();
    $this->actingAs($customer)->patch(route('admin.fields.toggle', $field))->assertForbidden();
    $this->actingAs($customer)->delete(route('admin.fields.destroy', $field))->assertForbidden();
});

test('admin can list, search, filter, and paginate fields', function () {
    $admin = User::factory()->admin()->create();

    Field::factory()->count(11)->futsal()->create(['is_active' => true]);
    Field::factory()->badminton()->inactive()->create(['name' => 'Badminton Khusus']);

    $this->actingAs($admin)
        ->get(route('admin.fields.index'))
        ->assertOk()
        ->assertSee('Kelola Lapangan');

    $this->actingAs($admin)
        ->get(route('admin.fields.index', [
            'search' => 'Khusus',
            'sport_type' => SportType::Badminton->value,
            'status' => 'inactive',
        ]))
        ->assertOk()
        ->assertSee('Badminton Khusus');
});

test('admin can create field with image upload', function () {
    Storage::fake('public');
    $admin = User::factory()->admin()->create();

    $file = UploadedFile::fake()->image('arena.jpg', 800, 600);

    $response = $this->actingAs($admin)->post(route('admin.fields.store'), [
        'name' => 'Futsal Arena Utama',
        'sport_type' => SportType::Futsal->value,
        'description' => 'Rumput sintetis berkualitas tinggi',
        'image' => $file,
        'open_time' => '08:00',
        'close_time' => '23:00',
        'is_active' => '1',
    ]);

    $response->assertRedirect(route('admin.fields.index'))
        ->assertSessionHas('success');

    $field = Field::query()->where('name', 'Futsal Arena Utama')->firstOrFail();

    expect($field->open_time)->toBe('08:00:00')
        ->and($field->close_time)->toBe('23:00:00')
        ->and($field->is_active)->toBeTrue()
        ->and($field->image)->not->toBeNull();

    Storage::disk('public')->assertExists($field->image);
});

test('field creation validates required fields and operational hours', function () {
    $admin = User::factory()->admin()->create();

    $response = $this->actingAs($admin)
        ->from(route('admin.fields.create'))
        ->post(route('admin.fields.store'), [
            'name' => '',
            'sport_type' => 'invalid',
            'open_time' => '22:00',
            'close_time' => '20:00',
        ]);

    $response->assertRedirect(route('admin.fields.create'))
        ->assertSessionHasErrors(['name', 'sport_type', 'close_time']);
});

test('field creation and update reject non-round operational hours', function () {
    $admin = User::factory()->admin()->create();
    $field = Field::factory()->create();

    $this->actingAs($admin)
        ->from(route('admin.fields.create'))
        ->post(route('admin.fields.store'), [
            'name' => 'Lapangan Non Bulat',
            'sport_type' => SportType::Futsal->value,
            'open_time' => '08:30',
            'close_time' => '22:15',
            'is_active' => '1',
        ])
        ->assertRedirect(route('admin.fields.create'))
        ->assertSessionHasErrors(['open_time', 'close_time']);

    $this->actingAs($admin)
        ->from(route('admin.fields.edit', $field))
        ->put(route('admin.fields.update', $field), [
            'name' => $field->name,
            'sport_type' => $field->sport_type->value,
            'open_time' => '08:00:30',
            'close_time' => '22:45:00',
            'is_active' => '1',
        ])
        ->assertRedirect(route('admin.fields.edit', $field))
        ->assertSessionHasErrors(['open_time', 'close_time']);
});

test('admin can update field, replace image, and toggle active status', function () {
    Storage::fake('public');
    $admin = User::factory()->admin()->create();

    $oldPath = UploadedFile::fake()->image('old.jpg')->store('fields', 'public');
    $field = Field::factory()->create([
        'image' => $oldPath,
        'is_active' => true,
    ]);

    $newImage = UploadedFile::fake()->image('new.png');

    $this->actingAs($admin)
        ->put(route('admin.fields.update', $field), [
            'name' => 'Nama Baru',
            'sport_type' => SportType::Badminton->value,
            'description' => 'Diperbarui',
            'image' => $newImage,
            'open_time' => '07:00',
            'close_time' => '22:00',
        ])
        ->assertRedirect(route('admin.fields.index'))
        ->assertSessionHas('success');

    $field->refresh();

    expect($field->name)->toBe('Nama Baru')
        ->and($field->sport_type)->toBe(SportType::Badminton)
        ->and($field->is_active)->toBeFalse()
        ->and($field->image)->not->toBe($oldPath);

    Storage::disk('public')->assertMissing($oldPath);
    Storage::disk('public')->assertExists($field->image);

    $this->actingAs($admin)
        ->patch(route('admin.fields.toggle', $field))
        ->assertRedirect();

    expect($field->fresh()->is_active)->toBeTrue();
});

test('field with active booking cannot be deleted but unused field can be deleted', function () {
    Storage::fake('public');
    $admin = User::factory()->admin()->create();

    $bookedField = Field::factory()->create();
    Booking::factory()->for($bookedField)->paid()->create();

    $this->actingAs($admin)
        ->from(route('admin.fields.index'))
        ->delete(route('admin.fields.destroy', $bookedField))
        ->assertRedirect(route('admin.fields.index'))
        ->assertSessionHas('error');

    expect(Field::query()->whereKey($bookedField->id)->exists())->toBeTrue();

    $unusedPath = UploadedFile::fake()->image('unused.jpg')->store('fields', 'public');
    $unusedField = Field::factory()->create(['image' => $unusedPath]);

    $this->actingAs($admin)
        ->delete(route('admin.fields.destroy', $unusedField))
        ->assertRedirect(route('admin.fields.index'))
        ->assertSessionHas('success');

    expect(Field::query()->whereKey($unusedField->id)->exists())->toBeFalse();
    Storage::disk('public')->assertMissing($unusedPath);
});
