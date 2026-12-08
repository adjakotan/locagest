<x-mail::message>
# Bonjour{{ $name ? ' '.$name : '' }},

**{{ $owner }}** vous confie la gestion du bien **{{ $property }}** sur LocaGest.

Vos droits sur ce bien : {{ $permissions }}.

<x-mail::button :url="$url">
Créer mon compte gestionnaire
</x-mail::button>

Ce lien est valable 7 jours et ne peut être utilisé qu'une seule fois.

Cordialement,<br>
L'équipe LocaGest
</x-mail::message>
