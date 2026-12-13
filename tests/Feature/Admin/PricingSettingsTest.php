<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

test('admins can view and update the exact global markup', function () {
    $admin = User::factory()->admin()->create();

    actingAs($admin)
        ->get(route('admin.pricing.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Pricing')
            ->where('markupPercentage', '0.000000000')
        );

    actingAs($admin)
        ->patch(route('admin.pricing.update'), [
            'markup_percentage' => '25.123456789',
        ])
        ->assertRedirect(route('admin.pricing.edit'));

    $this->assertDatabaseHas('application_settings', [
        'id' => 1,
        'markup_percentage' => '25.123456789',
        'updated_by' => $admin->id,
    ]);

    actingAs($admin)
        ->get(route('admin.pricing.edit'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('markupPercentage', '25.123456789')
            ->where('updatedBy', $admin->name)
            ->whereNot('updatedAt', null)
        );
});

test('guests and normal users cannot read or mutate pricing settings', function () {
    $user = User::factory()->create();

    $this->get(route('admin.pricing.edit'))->assertRedirect(route('login'));
    $this->patch(route('admin.pricing.update'))->assertRedirect(route('login'));

    actingAs($user)->get(route('admin.pricing.edit'))->assertForbidden();

    actingAs($user)
        ->patch(route('admin.pricing.update'), ['markup_percentage' => '50'])
        ->assertForbidden();

    $this->assertDatabaseHas('application_settings', [
        'id' => 1,
        'markup_percentage' => '0.000000000',
        'updated_by' => null,
    ]);
});

test('admins can set the inclusive markup boundaries', function (string $markup) {
    $admin = User::factory()->admin()->create();

    actingAs($admin)
        ->patch(route('admin.pricing.update'), ['markup_percentage' => $markup])
        ->assertRedirect(route('admin.pricing.edit'))
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('application_settings', [
        'id' => 1,
        'markup_percentage' => $markup,
    ]);
})->with([
    'zero percent' => '0.000000000',
    'one thousand percent' => '1000.000000000',
]);

test('markup rejects values outside its precision and bounds', function (string $markup) {
    $admin = User::factory()->admin()->create();

    actingAs($admin)
        ->patch(route('admin.pricing.update'), ['markup_percentage' => $markup])
        ->assertSessionHasErrors('markup_percentage');

    $this->assertDatabaseHas('application_settings', [
        'id' => 1,
        'markup_percentage' => '0.000000000',
        'updated_by' => null,
    ]);
})->with([
    'negative' => '-0.000000001',
    'above maximum' => '1000.000000001',
    'more than nine decimals' => '1.1234567890',
    'not a decimal' => 'twenty-five',
    'exponential notation' => '1e2',
]);
