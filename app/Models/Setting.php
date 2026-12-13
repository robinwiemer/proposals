<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Setting extends Model
{
    public const CONTRACT_EMAIL_MESSAGE = "Guten Tag {{kontakt}}!\n\nHier finden Sie Ihren Vertrag für {{angebot}}.\n\nFreundliche Grüße\n{{absender}}";

    public const MENU_FONTS = [
        'Inter' => 'Inter,system-ui,sans-serif',
        'Roboto' => 'Roboto,Arial,sans-serif',
        'Roboto Condensed' => '"Roboto Condensed",Arial,sans-serif',
        'Georgia' => 'Georgia,serif',
    ];
    protected $guarded = [];
    protected function casts(): array { return ['data' => 'array']; }
    public static function defaults(): array
    {
        return [
            'company' => 'Dein Unternehmen', 'logo' => null, 'color' => '#167c67',
            'font' => 'Inter', 'currency' => 'EUR', 'tax_rate' => '19.00',
            'sender_name' => 'Dein Unternehmen', 'sender_email' => '',
            'email_subject' => 'Ihr Angebot: {{angebot}}',
            'email_message' => "Guten Tag {{kontakt}}!\n\nHier finden Sie Ihr Angebot für {{angebot}}.\n\nFreundliche Grüße\n{{absender}}",
            'pdf_enabled' => true, 'continuous_scroll' => false,
            'menu_logo' => null, 'menu_font' => 'Inter', 'menu_background' => '#ffffff', 'menu_text_color' => '#7b858f',
            'menu_active_background' => '#eff5f0', 'menu_active_text_color' => '#167c67',
        ];
    }
    public static function current(): array
    {
        $defaults = self::defaults();
        $settings = array_replace($defaults, static::query()->first()?->data ?? []);
        $settings['email_message'] = self::useDocumentTitleInMail($settings['email_message'] ?? $defaults['email_message']);
        return $settings;
    }
    public static function useDocumentTitleInMail(string $message): string
    {
        return preg_replace('/(\b(?:Angebot|Vertrag)\h+für\h+)\{\{kunde\}\}/iu', '$1{{angebot}}', $message) ?? $message;
    }
    public static function menuStyles(array $settings): array
    {
        return [
            '--menu-font' => self::MENU_FONTS[$settings['menu_font']] ?? self::MENU_FONTS['Inter'],
            '--menu-background' => $settings['menu_background'],
            '--menu-text' => $settings['menu_text_color'],
            '--menu-active-background' => $settings['menu_active_background'],
            '--menu-active-text' => $settings['menu_active_text_color'],
        ];
    }
}
