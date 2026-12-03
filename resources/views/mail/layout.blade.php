{{-- Fixed mail layout (a file, never from the database). $body is the template already rendered by TemplateRenderer. --}}
<!DOCTYPE html>
<html lang="hr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
</head>
<body style="margin:0;padding:0;background:#f1f5f9;font-family:-apple-system,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#0f172a;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f1f5f9;padding:24px 12px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#ffffff;border-radius:12px;overflow:hidden;">
                    <tr>
                        <td style="background:#047857;padding:20px 28px;color:#ffffff;font-size:18px;font-weight:600;">
                            @if ($clinic->logo_path)
                                <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($clinic->logo_path) }}" alt="{{ $clinic->name }}" style="max-height:48px;display:block;">
                            @else
                                {{ $clinic->name }}
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:28px;font-size:15px;line-height:1.6;">
                            <style>
                                a { color: #047857; }
                                table.markdown td, table.markdown th { padding: 4px 8px; border-bottom: 1px solid #e2e8f0; text-align: left; }
                            </style>
                            {{ $body }}
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:16px 28px;background:#f8fafc;color:#64748b;font-size:12px;line-height:1.5;">
                            {{ $clinic->name }}@if ($clinic->phone) · {{ $clinic->phone }}@endif @if ($clinic->email) · {{ $clinic->email }}@endif
                            @if ($clinic->website)<br><a href="{{ $clinic->website }}" style="color:#64748b;">{{ $clinic->website }}</a>@endif
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
