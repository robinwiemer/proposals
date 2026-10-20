<?php
namespace Database\Seeders;
use App\Models\{Customer, Product, Proposal, Template, User};
use App\Services\{ProposalWorkflow, Pricing};
use Illuminate\Database\Seeder;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $user=User::where('role','admin')->first();
        if (!$user) { $this->command?->warn('Bitte zuerst proposals:admin ausführen.'); return; }
        $this->call(TemplateSeeder::class);
        foreach ([['Strategieworkshop','1200.00','once'],['Konzeption & Gestaltung','2400.00','once'],['Laufende Betreuung','750.00','month']] as [$name,$price,$billing]) Product::firstOrCreate(['name'=>$name],['description'=>'Beispielleistung – vor Verwendung anpassen.','unit_price'=>$price,'tax_rate'=>'19.00','billing'=>$billing]);
        $workflow=app(ProposalWorkflow::class);
        foreach ([
            ['Nordlicht Studio','Mara Hansen','Website & Markenauftritt','Projektangebot','open',0],
            ['Berg & Tal','Jonas Weber','Strategie für den nächsten Schritt','Beratung & Strategie','accepted',1],
            ['Studio Morgen','Lena Fischer','Ein verlässlicher Partner','Laufende Betreuung','draft',0],
            ['Forma Architektur','Paul Sommer','Eine neue digitale Adresse','Projektangebot','open',2],
            ['Atelier Grün','Emma Neumann','Klarheit für die neue Saison','Beratung & Strategie','accepted',3],
            ['Kollektiv West','Tom Berger','Gemeinsam wachsen','Laufende Betreuung','draft',1],
        ] as $i=>[$company,$name,$title,$templateName,$status,$months]) {
            $customer=Customer::firstOrCreate(['company'=>$company.' (Demo)'],['address'=>'Musterstraße 12, 10115 Berlin','notes'=>'Fiktiver Demonstrationskunde.']);
            $contact=$customer->contacts()->firstOrCreate(['email'=>'kontakt'.$i.'@example.test'],['name'=>$name]);
            if(Proposal::where('number','DEMO-'.str_pad($i+1,3,'0',STR_PAD_LEFT))->exists())continue;
            $proposal=Proposal::create(['customer_id'=>$customer->id,'user_id'=>$user->id,'title'=>$title,'number'=>'DEMO-'.str_pad($i+1,3,'0',STR_PAD_LEFT),'content'=>Template::where('name',$templateName)->first()->content,'status'=>'draft','currency'=>'EUR']);
            $workflow->event($proposal,'created',['name'=>$user->name]);
            if($status!=='draft') {
                $version=$workflow->publish($proposal,1);$proposal->refresh();
                $recipient=$workflow->recipient($proposal,['name'=>$name,'email'=>$contact->email,'is_signer'=>true]);
                if($status==='accepted') {
                    $workflow->accept($recipient,$version->id,[],['name'=>$name,'method'=>'typed','ip_address'=>'127.0.0.1','user_agent'=>'proposals DemoSeeder']);
                } else {
                    $recipient->update(['opened_at'=>now()->subHours(3)]);
                    $workflow->event($proposal,'opened',[],$recipient);
                }
                // Demo chronology only; immutable signature evidence is never rewritten.
                $proposal->refresh()->update(['published_at'=>now()->subMonths($months)->subDays(2)]);
            }
            $proposal->update(['created_at'=>now()->subMonths($months)->subDays(4)]);
        }
    }
}
