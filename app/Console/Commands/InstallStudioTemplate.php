<?php

namespace App\Console\Commands;

use App\Models\{Asset, Template, User};
use App\Services\{DocumentContent, Pricing};
use Illuminate\Console\Command;
use Illuminate\Support\Facades\{DB, Storage};

class InstallStudioTemplate extends Command
{
    protected $signature = 'proposals:install-studio-template {--user= : Benutzer-ID für die importierten Bilder}';

    protected $description = 'Legt die bearbeitbare Musikproduktionsvorlage aus dem Michael-Paul-Design an.';

    public function handle(DocumentContent $documents, Pricing $pricing): int
    {
        $directory = resource_path('templates/studio');
        $definition = json_decode(file_get_contents($directory.'/template.json'), true, flags: JSON_THROW_ON_ERROR);
        if ($existing = Template::where('name', $definition['name'])->first()) {
            $this->info('Vorlage bereits vorhanden: '.route('templates.edit', $existing));
            return self::SUCCESS;
        }

        $user = $this->option('user')
            ? User::where('active', true)->find($this->option('user'))
            : User::where('active', true)->where('role', 'admin')->orderBy('id')->first();
        if (!$user) {
            $this->error('Bitte einen aktiven Administrator anlegen oder --user=ID angeben.');
            return self::FAILURE;
        }

        $disk = config('filesystems.default');
        $template = DB::transaction(function () use ($definition, $directory, $user, $documents, $pricing, $disk) {
            $assets = [];
            foreach ($definition['assets'] as $key => $filename) {
                $source = $directory.'/images/'.$filename;
                $path = 'assets/studio/'.hash_file('sha256', $source).'.'.pathinfo($filename, PATHINFO_EXTENSION);
                if (!Storage::disk($disk)->exists($path)) {
                    if (!Storage::disk($disk)->put($path, file_get_contents($source))) {
                        throw new \RuntimeException('Bild konnte nicht gespeichert werden: '.$filename);
                    }
                }
                $asset = Asset::firstOrCreate(['disk' => $disk, 'path' => $path], [
                    'user_id' => $user->id, 'name' => $filename,
                    'mime' => mime_content_type($source), 'size' => filesize($source),
                ]);
                $assets[$key] = $asset->id;
            }
            $content = $definition['content'];
            $content['cover']['asset_id'] = $assets[$content['cover']['asset_ref']];
            $content['cover']['logo_asset_id'] = $assets[$content['cover']['logo_asset_ref']];
            unset($content['cover']['asset_ref'], $content['cover']['logo_asset_ref']);
            foreach ($content['sections'] as &$section) {
                foreach ($section['blocks'] as &$block) {
                    if (isset($block['asset_ref'])) {
                        $block['asset_id'] = $assets[$block['asset_ref']];
                        unset($block['asset_ref']);
                    }
                }
                unset($block);
            }
            unset($section);
            $content = $documents->clean($content);
            $pricing->calculate($content);
            return Template::create([
                'name' => $definition['name'], 'category' => $definition['category'],
                'description' => $definition['description'], 'content' => $content,
            ]);
        });

        $this->info('Vorlage angelegt: '.route('templates.edit', $template));
        return self::SUCCESS;
    }
}
