<!DOCTYPE html>
<html lang="fr">
<body style="font-family: sans-serif; color: #1C2027;">
    <h1 style="font-size: 18px;">Nouveau message de contact</h1>
    <p><strong>Nom :</strong> {{ $contactMessage->name }}</p>
    <p><strong>E-mail :</strong> {{ $contactMessage->email }}</p>
    @if ($contactMessage->phone)
        <p><strong>Téléphone :</strong> {{ $contactMessage->phone }}</p>
    @endif
    <p><strong>Message :</strong></p>
    <p style="white-space: pre-line;">{{ $contactMessage->message }}</p>
    <p style="color: #535C6A; font-size: 13px;">Répondre à ce mail écrit directement à {{ $contactMessage->name }}.</p>
</body>
</html>
