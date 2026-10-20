<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Setting extends Model
{
    protected $guarded = [];
    protected function casts(): array { return ['data' => 'array']; }
    public static function defaults(): array
    {
        return [
            'company' => 'Dein Unternehmen', 'logo' => null, 'color' => '#167c67',
            'font' => 'Inter', 'currency' => 'EUR', 'tax_rate' => '19.00',
            'sender_name' => 'Dein Unternehmen', 'sender_email' => '',
            'email_subject' => 'Ihr Angebot: {{angebot}}',
            'email_message' => "Hallo {{kontakt}},\n\nvielen Dank für das gute Gespräch. Hier finden Sie unser Angebot für {{kunde}}.\n\nWir freuen uns auf die Zusammenarbeit!\n{{absender}}",
            'pdf_enabled' => true,
        ];
    }
    public static function current(): array
    {
        return array_replace(self::defaults(), static::query()->first()?->data ?? []);
    }
}
