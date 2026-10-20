<?php
namespace Database\Seeders;

use App\Models\{Template, ContentSnippet};
use App\Services\DocumentContent;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class TemplateSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['Projektangebot', 'Ein klarer Plan, vom ersten Gespräch bis zum fertigen Ergebnis.', 'Projekt', '#183f3b', 'Gemeinsam etwas Großes gestalten.', 'Projektkonzeption', '2400.00', 'once'],
            ['Beratung & Strategie', 'Raum für gute Fragen, neue Perspektiven und klare Entscheidungen.', 'Beratung', '#655a46', 'Neue Perspektiven. Klare nächste Schritte.', 'Strategieworkshop', '1200.00', 'once'],
            ['Laufende Betreuung', 'Eine verlässliche Partnerschaft mit transparentem monatlichem Umfang.', 'Betreuung', '#344d66', 'An Ihrer Seite. Auch morgen.', 'Monatliche Betreuung', '750.00', 'month'],
        ] as [$name,$description,$category,$color,$headline,$product,$price,$billing]) {
            $content = DocumentContent::blank();
            $content['cover'] = ['title' => '{{angebot}}', 'subtitle' => $headline.' Ein Vorschlag für {{kunde}}.', 'color' => $color, 'asset_id' => null];
            $content['sections'][0]['title'] = 'Unser gemeinsamer Weg';
            $content['sections'][0]['blocks'][0]['html'] = '<h2>'.$headline.'</h2><p>Hallo {{kontakt}},</p><p>gute Zusammenarbeit beginnt mit einem gemeinsamen Verständnis. Wir haben Ihre Ziele aufgenommen und einen Vorschlag entwickelt, der Raum für Ihre Anforderungen lässt.</p><p>Auf den folgenden Seiten finden Sie unseren Ansatz, die vorgesehenen Leistungen und Ihre Investition. Lassen Sie uns gemeinsam den nächsten Schritt gehen.</p><p>Herzliche Grüße<br>{{absender}}</p>';
            array_splice($content['sections'],1,0,[['id'=>(string)Str::uuid(),'title'=>'Ansatz & Zusammenarbeit','blocks'=>[
                ['id'=>(string)Str::uuid(),'type'=>'text','html'=>'<h2>Ein klarer Weg zum Ergebnis.</h2><h3>01 / Verstehen</h3><p>In einem gemeinsamen Auftaktgespräch klären wir Ziele, Anforderungen und Prioritäten. Sie bringen Ihre Perspektive mit, wir die richtigen Fragen.</p><h3>02 / Gestalten</h3><p>Wir entwickeln die Lösung in nachvollziehbaren Schritten. Regelmäßige Abstimmungen sorgen dafür, dass Sie jederzeit wissen, wo wir stehen.</p><h3>03 / Gemeinsam abschließen</h3><p>Wir prüfen das Ergebnis zusammen, dokumentieren die nächsten Schritte und schaffen eine gute Grundlage für die weitere Zusammenarbeit.</p>'],
            ]]]);
            $content['sections'][2]['blocks'][0]['items'] = [
                ['id'=>(string)Str::uuid(),'name'=>$product,'description'=>'Vorbereitung, gemeinsame Abstimmung und dokumentierte Ergebnisse. Umfang und Termine stimmen wir vor dem Start gemeinsam ab.','unit_price'=>$price,'quantity'=>'1','tax_rate'=>'19.00','billing'=>$billing,'kind'=>'fixed','selected'=>true,'editable_quantity'=>false,'discount_type'=>'percent','discount_value'=>'0'],
                ['id'=>(string)Str::uuid(),'name'=>'Zusätzlicher Abstimmungstermin','description'=>'Ein weiterer Termin für Fragen, Feedback und die nächsten Schritte.','unit_price'=>'180.00','quantity'=>'1','tax_rate'=>'19.00','billing'=>'once','kind'=>'optional','selected'=>false,'editable_quantity'=>true,'discount_type'=>'percent','discount_value'=>'0'],
            ];
            Template::firstOrCreate(['name'=>$name], ['description'=>$description,'category'=>$category,'content'=>$content]);
        }
        ContentSnippet::firstOrCreate(['name'=>'So arbeiten wir zusammen'], ['kind'=>'block','content'=>[
            'id'=>(string)Str::uuid(),'type'=>'text','html'=>'<h2>Transparent. Persönlich. Gemeinsam.</h2><p>Sie haben einen festen Ansprechpartner. Wir halten Sie regelmäßig auf dem Laufenden, sprechen offene Fragen frühzeitig an und stimmen zusätzliche Leistungen vorab mit Ihnen ab.</p>',
        ]]);
    }
}
