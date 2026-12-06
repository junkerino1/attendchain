{{-- Author: Chaw Chun Jia (2509815) | Module 5: AWS SES Notification Email Template --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $alertSubject }}</title>
</head>
<body style="font-family: Arial, sans-serif; background-color: #f8fafc; color: #1e293b; padding: 24px;">
    <div style="max-width: 600px; margin: 0 auto; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 8px; padding: 24px;">
        <div style="border-bottom: 2px solid #0f172a; padding-bottom: 12px; margin-bottom: 18px;">
            <strong style="font-size: 18px; color: #0f172a;">AttendChain — TAR UMT</strong>
            <div style="font-size: 12px; color: #64748b; text-transform: uppercase; letter-spacing: 0.05em;">
                Event: {{ str_replace('_', ' ', $eventType) }}
            </div>
        </div>

        <p>Dear {{ $recipientName }},</p>

        <h2 style="font-size: 16px; color: #0f172a; margin-top: 8px;">{{ $alertSubject }}</h2>

        <p style="line-height: 1.6; white-space: pre-line;">{{ $alertMessage }}</p>

        @if (! empty($metadata))
            <table style="width: 100%; border-collapse: collapse; margin-top: 16px; font-size: 13px;">
                @foreach ($metadata as $key => $value)
                    <tr>
                        <td style="padding: 6px 8px; border-bottom: 1px solid #e2e8f0; color: #475569; font-weight: bold;">
                            {{ ucwords(str_replace('_', ' ', (string) $key)) }}
                        </td>
                        <td style="padding: 6px 8px; border-bottom: 1px solid #e2e8f0; color: #0f172a;">
                            {{ is_bool($value) ? ($value ? 'Yes' : 'No') : (is_scalar($value) ? (string) $value : json_encode($value)) }}
                        </td>
                    </tr>
                @endforeach
            </table>
        @endif

        <p style="margin-top: 24px; font-size: 12px; color: #64748b;">
            This is an automated alert from AttendChain (TAR UMT). Please do not reply directly to this message.
        </p>
    </div>
</body>
</html>
