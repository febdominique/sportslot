<?php

use App\Models\BlockedSlot;
use App\Models\Field;
use App\Models\User;

test('guest and customer cannot access admin blocked slot routes', function () {
    $customer = User::factory()->customer()->create();

    $this->get(route('admin.blocked-slots.index'))->assertRedirect(route('login', absolute: false));
    $this->actingAs($customer)->get(route('admin.blocked-slots.index'))->assertForbidden();
    $this->actingAs($customer)->post(route('admin.blocked-slots.store'), [])->assertForbidden();
});

test('admin can create, update, filter, and delete blocked slots', function () {
    $admin = User::factory()->admin()->create();
    $field = Field::factory()->create(['name' => 'Futsal A']);

    $this->actingAs($admin)
        ->post(route('admin.blocked-slots.store'), [
            'field_id' => $field->id,
            'date' => '2026-12-10',
            'start_time' => '13:00',
            'end_time' => '15:00',
            'reason' => 'Perawatan lampu arena',
        ])
        ->assertRedirect(route('admin.blocked-slots.index'))
        ->assertSessionHas('success');

    $slot = BlockedSlot::query()->firstOrFail();

    expect($slot->created_by)->toBe($admin->id)
        ->and($slot->reason)->toBe('Perawatan lampu arena')
        ->and($slot->start_time)->toBe('13:00:00');

    $this->actingAs($admin)
        ->get(route('admin.blocked-slots.index', ['field_id' => $field->id, 'date' => '2026-12-10']))
        ->assertOk()
        ->assertSee('Perawatan lampu arena');

    $this->actingAs($admin)
        ->put(route('admin.blocked-slots.update', $slot), [
            'field_id' => $field->id,
            'date' => '2026-12-10',
            'start_time' => '14:00',
            'end_time' => '16:00',
            'reason' => 'Turnamen komunitas',
        ])
        ->assertRedirect(route('admin.blocked-slots.index'))
        ->assertSessionHas('success');

    expect($slot->fresh()->reason)->toBe('Turnamen komunitas');

    $this->actingAs($admin)
        ->delete(route('admin.blocked-slots.destroy', $slot))
        ->assertRedirect(route('admin.blocked-slots.index'))
        ->assertSessionHas('success');

    expect(BlockedSlot::query()->whereKey($slot->id)->exists())->toBeFalse();
});

test('blocked slot validates required reason, valid time range, and rejects overlap on same date', function () {
    $admin = User::factory()->admin()->create();
    $field = Field::factory()->create();

    $this->actingAs($admin)
        ->from(route('admin.blocked-slots.create'))
        ->post(route('admin.blocked-slots.store'), [
            'field_id' => 99999,
            'date' => 'bukan-tanggal',
            'start_time' => '15:00',
            'end_time' => '14:00',
            'reason' => '',
        ])
        ->assertRedirect(route('admin.blocked-slots.create'))
        ->assertSessionHasErrors(['field_id', 'date', 'end_time', 'reason']);

    BlockedSlot::factory()->for($field)->create([
        'date' => '2026-12-11',
        'start_time' => '10:00:00',
        'end_time' => '12:00:00',
        'created_by' => $admin->id,
    ]);

    $this->actingAs($admin)
        ->from(route('admin.blocked-slots.create'))
        ->post(route('admin.blocked-slots.store'), [
            'field_id' => $field->id,
            'date' => '2026-12-11',
            'start_time' => '11:00',
            'end_time' => '13:00',
            'reason' => 'Bentrok',
        ])
        ->assertRedirect(route('admin.blocked-slots.create'))
        ->assertSessionHasErrors('start_time');

    $this->actingAs($admin)
        ->from(route('admin.blocked-slots.create'))
        ->post(route('admin.blocked-slots.store'), [
            'field_id' => $field->id,
            'date' => '11-12-2026',
            'start_time' => '13:00',
            'end_time' => '15:00',
            'reason' => 'Format tanggal salah',
        ])
        ->assertRedirect(route('admin.blocked-slots.create'))
        ->assertSessionHasErrors('date');

    $this->actingAs($admin)
        ->from(route('admin.blocked-slots.create'))
        ->post(route('admin.blocked-slots.store'), [
            'field_id' => $field->id,
            'date' => '2026-12-12',
            'start_time' => '13:30',
            'end_time' => '15:15',
            'reason' => 'Menit tidak bulat',
        ])
        ->assertRedirect(route('admin.blocked-slots.create'))
        ->assertSessionHasErrors(['start_time', 'end_time']);
});
