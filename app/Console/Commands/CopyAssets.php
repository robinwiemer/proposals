<?php

namespace App\Console\Commands;

use App\Models\Asset;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class CopyAssets extends Command
{
    protected $signature = 'proposals:copy-assets {--from=local} {--to=s3} {--apply : Dateien kopieren, prüfen und Speicherzuordnung umstellen}';

    protected $description = 'Bereitet einen Speicherwechsel vor; Quelldateien bleiben als Rückfallkopie erhalten.';

    public function handle(): int
    {
        $from = $this->option('from');
        $to = $this->option('to');
        if ($from === $to || !config('filesystems.disks.'.$from) || !config('filesystems.disks.'.$to)) {
            $this->error('Bitte zwei unterschiedliche, konfigurierte Speicher angeben.');
            return self::FAILURE;
        }

        $query = Asset::where('disk', $from);
        $this->info($query->count().' Bilder: '.$from.' → '.$to);
        if (!$this->option('apply')) {
            $this->info('Vorschau ohne Änderungen. Mit --apply kopieren und nach Inhaltsprüfung umstellen.');
            return self::SUCCESS;
        }

        $source = Storage::disk($from);
        $target = Storage::disk($to);
        $copied = 0;
        foreach ($query->lazyById(100) as $asset) {
            try {
                $expected = $this->checksum($source->readStream($asset->path));
                if (!$target->exists($asset->path)) {
                    $stream = $source->readStream($asset->path);
                    if (!is_resource($stream)) throw new \RuntimeException('Quelldatei ist nicht lesbar.');
                    try {
                        if (!$target->put($asset->path, $stream, ['mimetype' => $asset->mime])) {
                            throw new \RuntimeException('Zieldatei konnte nicht geschrieben werden.');
                        }
                    } finally {
                        fclose($stream);
                    }
                }
                // Never overwrite an existing object or trust a multipart ETag.
                if (!hash_equals($expected, $this->checksum($target->readStream($asset->path)))) {
                    throw new \RuntimeException('Der Zielinhalt weicht von der Quelle ab.');
                }
                if (Asset::whereKey($asset->id)->where('disk', $from)->update(['disk' => $to]) !== 1) {
                    throw new \RuntimeException('Die Speicherzuordnung wurde zwischenzeitlich geändert.');
                }
                $copied++;
            } catch (\Throwable $exception) {
                report($exception);
                $this->error('Abbruch bei Bild '.$asset->id.'. Details im Anwendungslog. '.$copied.' Bilder bereits umgestellt; Quelldateien bleiben erhalten.');
                return self::FAILURE;
            }
        }

        $this->info($copied.' Bilder geprüft und auf '.$to.' umgestellt. Quelldateien bleiben erhalten.');
        return self::SUCCESS;
    }

    private function checksum($stream): string
    {
        if (!is_resource($stream)) throw new \RuntimeException('Datei ist nicht lesbar.');
        try {
            $hash = hash_init('sha256');
            if (hash_update_stream($hash, $stream) === false) throw new \RuntimeException('Datei konnte nicht vollständig gelesen werden.');
            return hash_final($hash);
        } finally {
            fclose($stream);
        }
    }
}
