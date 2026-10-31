<?php

namespace Tests\Feature;

use App\Models\{Customer, Proposal, Setting, Template, User};
use App\Services\{DocumentContent, ProposalWorkflow};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_existing_settings_default_to_separate_sections(): void
    {
        Setting::create(['data' => ['company' => 'Bestehendes Unternehmen']]);
        $this->assertFalse(Setting::current()['continuous_scroll']);
        $response = $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get(route('settings.edit'))->assertOk()
            ->assertSee('Durchscrollen zwischen Abschnitten erlauben')->assertSee('Menü im Proposal');
        $directory = storage_path('app/test-fixtures');
        if (!is_dir($directory)) mkdir($directory, 0775, true);
        file_put_contents($directory.'/settings.html', $response->getContent());
    }

    public function test_global_navigation_can_be_toggled_for_published_links_and_previews(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $customer = Customer::create(['company' => 'Beispielkunde']);
        $content = DocumentContent::blank();
        $proposal = Proposal::create([
            'customer_id' => $customer->id, 'user_id' => $admin->id,
            'title' => 'Navigation testen', 'number' => 'NAV-1', 'currency' => 'EUR', 'content' => $content,
        ]);
        $template = Template::create(['name' => 'Navigation', 'category' => 'Projekt', 'content' => $content]);
        $workflow = app(ProposalWorkflow::class);
        $version = $workflow->publish($proposal, 1);
        $recipient = $workflow->recipient($proposal->fresh(), ['name' => 'Alex Beispiel', 'email' => 'alex@example.test', 'is_signer' => true]);
        $snapshot = $version->snapshot;

        foreach ([true, false] as $enabled) {
            $settings = array_replace(Setting::current(), [
                'continuous_scroll' => $enabled ? '1' : '0',
                'menu_font' => $enabled ? 'Georgia' : 'Roboto Condensed',
                'menu_background' => '#202020', 'menu_text_color' => '#eeeeee',
                'menu_active_background' => '#ffcc3e', 'menu_active_text_color' => '#222222',
            ]);
            $this->actingAs($admin)->put(route('settings.update'), $settings)->assertSessionHasNoErrors()->assertRedirect();
            $this->assertSame($enabled, (bool) Setting::current()['continuous_scroll']);
            $menuStyles = Setting::menuStyles($settings);
            $this->assertSame($menuStyles, Setting::menuStyles(Setting::current()));

            foreach ([route('proposals.preview', $proposal), route('templates.preview', $template)] as $url) {
                $response = $this->get($url)->assertOk()->assertSee('"continuousScroll":'.($enabled ? 'true' : 'false'), false);
                foreach ($menuStyles as $property=>$value) $response->assertSee($property.':'.$value.';');
            }
            auth()->logout();
            $response = $this->get($recipient->link())->assertOk()->assertSee('"continuousScroll":'.($enabled ? 'true' : 'false'), false);
            foreach ($menuStyles as $property=>$value) $response->assertSee($property.':'.$value.';');
            $this->assertSame($snapshot, $version->fresh()->snapshot);
            $this->assertSame($version->hash, $version->fresh()->hash);
            $this->assertSame($version->id, $proposal->fresh()->published_version_id);
        }
    }

    public function test_invalid_navigation_setting_is_rejected_without_overwriting_settings(): void
    {
        Setting::create(['id' => 1, 'data' => Setting::defaults()]);
        $before = Setting::current();
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->put(route('settings.update'), array_replace($before, ['continuous_scroll' => 'invalid']))
            ->assertSessionHasErrors('continuous_scroll');
        $this->assertSame($before, Setting::current());
    }

    public function test_members_cannot_change_global_navigation(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'member']))
            ->put(route('settings.update'), array_replace(Setting::defaults(), ['continuous_scroll' => true]))
            ->assertForbidden();
        $this->assertFalse(Setting::current()['continuous_scroll']);
    }

    public function test_invalid_menu_styles_are_rejected_without_changing_settings(): void
    {
        $before = Setting::current();
        $invalid = [
            'menu_font'=>'Georgia; color:red', 'menu_background'=>'red',
            'menu_text_color'=>'#fff', 'menu_active_background'=>'#123456;background:red',
            'menu_active_text_color'=>'#gggggg',
        ];
        $this->actingAs(User::factory()->create(['role'=>'admin']))
            ->put(route('settings.update'), array_replace($before, $invalid))
            ->assertSessionHasErrors(array_keys($invalid));
        $this->assertSame($before, Setting::current());
    }

    public function test_submitting_an_older_settings_form_preserves_menu_styles(): void
    {
        $settings = array_replace(Setting::defaults(), ['menu_font'=>'Georgia', 'menu_background'=>'#222222']);
        Setting::create(['id'=>1, 'data'=>$settings]);
        $form = array_filter($settings, fn ($key)=>!str_starts_with($key, 'menu_'), ARRAY_FILTER_USE_KEY);
        $this->actingAs(User::factory()->create(['role'=>'admin']))
            ->put(route('settings.update'), $form)->assertSessionHasNoErrors();
        $this->assertSame(Setting::menuStyles($settings), Setting::menuStyles(Setting::current()));
    }
}
