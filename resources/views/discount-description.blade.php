@if($item['discount_type']==='percent')
{{ number_format((float)$item['discount_value'], 2, ',', '.') }} % Rabatt auf die Nettosumme dieser Tabelle
@else
{{ number_format((float)$item['discount_value'], 2, ',', '.') }} {{ $snapshot['currency'] }} Rabatt netto
@endif
