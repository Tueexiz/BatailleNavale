{{-- L'habillage de tous les emails. Tableaux et styles dans les balises : c'est ce que lisent Gmail et Outlook --}}
@php
    $texteStyle = "font-family:Archivo,'Helvetica Neue',Arial,sans-serif;color:#0b2f3d;";
    $titreStyle = "font-family:'Archivo Black','Arial Black',Arial,sans-serif;font-weight:900;color:#0b2f3d;";
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light only">
    <meta name="supported-color-schemes" content="light only">
    <title>{{ $sujet }}</title>
    <style>
        @import url('https://fonts.bunny.net/css?family=archivo:400,600|archivo-black:400&display=swap');
        @media (max-width: 480px) { .marge { padding-left: 24px !important; padding-right: 24px !important; } .code { font-size: 40px !important; } }
    </style>
</head>
<body style="margin:0;padding:0;background-color:#0e6a87;">
    <div style="display:none;max-height:0;overflow:hidden;">{{ $texte }}</div>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#0e6a87">
        <tr>
            <td align="center" style="padding:24px 12px;">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#f3efe6" style="max-width:560px;border-radius:24px;overflow:hidden;">
                    <tr>
                        <td bgcolor="#a9d3df" style="line-height:0;">
                            <a href="{{ url('/') }}"><img src="{{ asset('images/email.jpg') }}" width="560" alt="Bataille Navale" style="{{ $titreStyle }}display:block;width:100%;height:auto;border:0;font-size:28px;line-height:80px;text-align:center;"></a>
                        </td>
                    </tr>
                    <tr>
                        <td class="marge" style="padding:32px 40px 36px;">
                            <h1 style="{{ $titreStyle }}margin:0 0 12px;font-size:28px;line-height:34px;">{{ $titre }}</h1>
                            <p style="{{ $texteStyle }}margin:0 0 28px;font-size:17px;line-height:26px;">{{ $texte }}</p>
                            @if ($code)
                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                                    <tr><td class="code" align="center" bgcolor="#a9d3df" style="{{ $titreStyle }}padding:20px 8px;border-radius:16px;font-size:48px;line-height:56px;letter-spacing:6px;">{{ $code }}</td></tr>
                                </table>
                            @else
                                <table role="presentation" cellpadding="0" cellspacing="0" border="0">
                                    <tr><td align="center" bgcolor="#d81b74" style="border-radius:999px;"><a href="{{ $lien }}" style="{{ $texteStyle }}display:inline-block;padding:16px 32px;font-size:17px;line-height:22px;font-weight:600;color:#ffffff;text-decoration:none;">{{ $bouton }}</a></td></tr>
                                </table>
                            @endif
                            <p style="{{ $texteStyle }}margin:28px 0 0;font-size:14px;line-height:21px;color:#3c5964;">{{ $note }}</p>
                            @if ($lien)
                                <p style="{{ $texteStyle }}margin:16px 0 0;font-size:13px;line-height:19px;color:#3c5964;">Le bouton ne marche pas ? Copie cette adresse dans ton navigateur :<br><a href="{{ $lien }}" style="color:#3c5964;word-break:break-all;">{{ $lien }}</a></p>
                            @endif
                        </td>
                    </tr>
                </table>
                <p style="{{ $texteStyle }}margin:20px 0 0;font-size:13px;line-height:19px;color:#f3efe6;">Bataille Navale, sur <a href="{{ url('/') }}" style="color:#f3efe6;">{{ parse_url(config('app.url'), PHP_URL_HOST) }}</a></p>
            </td>
        </tr>
    </table>
</body>
</html>
