<?php

use App\Enums\ProductCategory;
use App\Filament\Dashboard\Resources\AlertRules\Pages\CreateAlertRule;
use App\Filament\Dashboard\Resources\AlertRules\Pages\EditAlertRule;
use App\Models\AlertRule;
use App\Models\NotificationChannel;
use App\Models\Product;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Arr;

use function Pest\Livewire\livewire;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->channel = NotificationChannel::factory()->for($this->user)->create();
    $this->token = $this->user->createToken('Pixel 9', ['app'])->plainTextToken;
    $this->outlook = Product::where('code', 'SPC.OUTLOOK')->sole();
    $this->outlook->update(['family' => 'spc_wpc', 'category' => ProductCategory::ConvectiveOutlooks]);
    $this->discussion = Product::factory()->create(['family' => 'spc_wpc', 'category' => ProductCategory::ConvectiveOutlooks, 'code' => 'SPC.MD-TEST']);
});

/** A save in the flat shape older and current app builds send. */
function ogsBody($test, array $extra = []): array
{
    return [
        'category' => 'spc_wpc', 'matching_mode' => 'nationwide', 'channel_ids' => [$test->channel->id],
        'product_ids' => [$test->outlook->id, $test->discussion->id], ...$extra,
    ];
}

function ogsWaits(AlertRule $rule, Product $product): bool
{
    return $rule->fresh()->waitsForGraphic($product->id);
}

it('saves the setting through the dashboard form and shows it on edit', function () {
    $this->actingAs($this->user);
    Filament::setCurrentPanel(Filament::getPanel('dashboard'));
    $component = livewire(CreateAlertRule::class)->fillForm(['category' => 'spc_wpc']);
    $table = 'data.product_settings.'.$this->outlook->category->value;
    $index = collect($component->get($table))->search(fn (array $row): bool => $row['product_id'] === $this->outlook->id);

    $component->assertSee('Wait for the outlook graphic')
        ->set("{$table}.{$index}.enabled", true)
        ->set("{$table}.{$index}.matching_mode", 'nationwide')
        ->set("{$table}.{$index}.wait_for_graphic", true)
        ->fillForm(['channel_ids' => [$this->channel->id]])
        ->call('create')
        ->assertHasNoFormErrors();

    $rule = AlertRule::sole();
    expect(ogsWaits($rule, $this->outlook))->toBeTrue();
    livewire(EditAlertRule::class, ['record' => $rule->getRouteKey()])->assertSet("{$table}.{$index}.wait_for_graphic", true);
});

it('saves the setting through the API', function (Closure $body) {
    $this->withToken($this->token)->postJson('/api/v1/alert-rules', $body($this))
        ->assertCreated()
        ->assertJsonPath('data.graphic_wait_product_ids', [$this->outlook->id]);

    expect(ogsWaits(AlertRule::sole(), $this->outlook))->toBeTrue();
})->with([
    'flat' => [fn ($test): array => ogsBody($test, ['graphic_wait_product_ids' => [$test->outlook->id]])],
    'per product' => [fn ($test): array => [
        'category' => 'spc_wpc', 'channel_ids' => [$test->channel->id],
        'product_settings' => [['product_id' => $test->outlook->id, 'matching_mode' => 'nationwide', 'wait_for_graphic' => true]],
    ]],
]);

it('keeps the stored setting when a client sends neither key, and clears it with an empty list', function () {
    $this->withToken($this->token)->postJson('/api/v1/alert-rules', ogsBody($this, ['graphic_wait_product_ids' => [$this->outlook->id]]))->assertCreated();
    $rule = AlertRule::sole();

    $this->withToken($this->token)->putJson("/api/v1/alert-rules/{$rule->id}", ogsBody($this))->assertOk();
    expect(ogsWaits($rule, $this->outlook))->toBeTrue();

    $this->withToken($this->token)->putJson("/api/v1/alert-rules/{$rule->id}", ogsBody($this, ['graphic_wait_product_ids' => []]))->assertOk();
    expect(ogsWaits($rule, $this->outlook))->toBeFalse();
});

it('ignores the setting for a product without a graphic', function () {
    $this->withToken($this->token)->postJson('/api/v1/alert-rules', ogsBody($this, ['graphic_wait_product_ids' => [$this->discussion->id]]))->assertCreated();

    expect(ogsWaits(AlertRule::sole(), $this->discussion))->toBeFalse();
});

it('tells the client which products have a graphic', function () {
    $options = $this->withToken($this->token)->getJson('/api/v1/alert-rule-options')->assertOk()->json();
    $flags = collect(Arr::dot($options))->filter(fn (mixed $value, string $key): bool => str_ends_with($key, '.has_graphic'));

    expect($flags->filter()->count())->toBe(1)->and($flags->count())->toBeGreaterThan(1);
});
