<?php
return [
    'required' => 'Das Feld :attribute ist erforderlich.', 'present' => 'Das Feld :attribute muss vorhanden sein.',
    'email' => 'Bitte eine gültige E-Mail-Adresse eingeben.', 'confirmed' => 'Die Bestätigung für :attribute stimmt nicht überein.',
    'min' => ['string' => ':attribute muss mindestens :min Zeichen enthalten.', 'numeric' => ':attribute muss mindestens :min betragen.', 'array' => ':attribute benötigt mindestens :min Eintrag.'],
    'max' => ['string' => ':attribute darf höchstens :max Zeichen enthalten.', 'numeric' => ':attribute darf höchstens :max betragen.', 'array' => ':attribute darf höchstens :max Einträge enthalten.', 'file' => 'Die Datei darf höchstens :max KB groß sein.'],
    'numeric' => ':attribute muss eine Zahl sein.', 'integer' => ':attribute muss eine ganze Zahl sein.',
    'decimal' => 'Bitte für :attribute eine Dezimalzahl mit zulässigen Nachkommastellen verwenden.',
    'in' => 'Die Auswahl für :attribute ist ungültig.', 'exists' => 'Der ausgewählte Eintrag existiert nicht.',
    'unique' => ':attribute ist bereits vergeben.', 'url' => 'Bitte eine gültige URL eingeben.',
    'date' => 'Bitte ein gültiges Datum eingeben.', 'after' => ':attribute muss nach :date liegen.',
    'accepted' => 'Bitte :attribute bestätigen.', 'current_password' => 'Das bisherige Passwort ist nicht korrekt.',
    'array' => ':attribute muss eine gültige Liste sein.', 'string' => ':attribute muss Text sein.',
    'regex' => 'Das Format von :attribute ist ungültig.', 'uuid' => ':attribute enthält eine ungültige Kennung.',
    'boolean' => ':attribute muss Ja oder Nein sein.', 'distinct' => ':attribute enthält doppelte Kennungen.',
    'image' => 'Bitte eine Bilddatei auswählen.', 'mimes' => 'Erlaubte Dateitypen: :values.',
    'dimensions' => 'Das Bild ist zu groß (maximal 6000 × 6000 Pixel).',
    'attributes' => ['name' => 'Name', 'email' => 'E-Mail-Adresse', 'password' => 'Passwort', 'title' => 'Titel', 'company' => 'Unternehmen', 'consent' => 'die Zustimmung', 'expires_at' => 'Ablaufdatum', 'content' => 'Dokumentinhalt', 'customer_id' => 'Kunde'],
];
