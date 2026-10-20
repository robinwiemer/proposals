@php
    $status = $exception->getStatusCode();
    [$title, $description] = match ($status) {
        403 => ['Dieser Bereich ist geschützt.', 'Sie haben für diesen Zugriff keine Berechtigung.'],
        404 => ['Diese Seite wurde nicht gefunden.', 'Prüfen Sie die Adresse oder wenden Sie sich an den Absender Ihres Angebots.'],
        409 => ['Der Dokumentstand hat sich geändert.', 'Laden Sie das Angebot neu. Bereits abgeschlossene Angebote können nicht mehr geändert werden.'],
        410 => ['Dieser Link ist nicht mehr gültig.', 'Das Angebot ist abgelaufen, archiviert oder der Link wurde widerrufen. Bitte wenden Sie sich an den Absender.'],
        419 => ['Ihre Sitzung ist abgelaufen.', 'Laden Sie die Seite neu und versuchen Sie es noch einmal.'],
        429 => ['Bitte einen Moment warten.', 'Es gab gerade zu viele Anfragen. Versuchen Sie es in einer Minute erneut.'],
        default => ['Die Anfrage konnte nicht ausgeführt werden.', 'Bitte laden Sie die Seite neu.'],
    };
@endphp
@include('errors.page')
