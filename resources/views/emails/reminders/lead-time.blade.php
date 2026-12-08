<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $leadTimeHeading }}</title>
</head>
<body style="margin:0; padding:0; background-color:#F4F6F5; font-family:-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; color:#10251C;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color:#F4F6F5; padding:28px 16px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="max-width:600px; background-color:#FFFFFF; border-radius:16px; overflow:hidden; border:1px solid #DCE5DF;">
                    <!-- Header -->
                    <tr>
                        <td style="background-color:#072F1F; padding:24px 28px;">
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0">
                                <tr>
                                    <td>
                                        <span style="display:inline-block; background-color:#B4F105; color:#072F1F; font-size:11px; font-weight:700; letter-spacing:0.06em; text-transform:uppercase; padding:4px 10px; border-radius:999px;">
                                            {{ $leadTimeBadge }}
                                        </span>
                                        <h1 style="margin:12px 0 4px 0; font-size:20px; line-height:1.3; font-weight:700; color:#FFFFFF;">
                                            {{ $leadTimeHeading }}
                                        </h1>
                                        <p style="margin:0; font-size:13px; color:#C4D9CE;">
                                            {{ $appName }} · Personal Network Reminder
                                        </p>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <!-- Body -->
                    <tr>
                        <td style="padding:28px;">
                            <p style="margin:0 0 18px 0; font-size:14px; line-height:1.5; color:#485E53;">
                                Hi {{ $ownerName }},
                            </p>

                            <div style="background-color:#F7FAF8; border:1px solid #E1EAE4; border-radius:12px; padding:18px 20px; margin-bottom:20px;">
                                <div style="font-size:12px; font-weight:600; text-transform:uppercase; letter-spacing:0.04em; color:#526C5F; margin-bottom:6px;">
                                    {{ $reminder->type }}
                                </div>
                                <div style="font-size:18px; font-weight:700; color:#072F1F; line-height:1.35; margin-bottom:14px;">
                                    {{ $reminder->title }}
                                </div>

                                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="font-size:14px; color:#1E362B;">
                                    @if ($contact)
                                        <tr>
                                            <td style="padding:5px 0; width:110px; color:#5F766A; vertical-align:top;">Contact</td>
                                            <td style="padding:5px 0; font-weight:600;">
                                                {{ $contact->full_name }}
                                                @if ($contact->job_title || $contact->company)
                                                    <div style="font-weight:400; font-size:13px; color:#5F766A; margin-top:2px;">
                                                        {{ collect([$contact->job_title, $contact->company])->filter()->implode(' · ') }}
                                                    </div>
                                                @endif
                                                @if ($contact->relationLoaded('circles') && $contact->circles->isNotEmpty())
                                                    <div style="font-weight:400; font-size:12px; color:#5F766A; margin-top:2px;">
                                                        Circles: {{ $contact->circles->pluck('name')->implode(', ') }}
                                                    </div>
                                                @endif
                                            </td>
                                        </tr>
                                    @endif

                                    <tr>
                                        <td style="padding:5px 0; width:110px; color:#5F766A; vertical-align:top;">Date</td>
                                        <td style="padding:5px 0; font-weight:600;">
                                            {{ $remindDateLabel }}@if ($remindTimeLabel) at {{ $remindTimeLabel }}@endif
                                        </td>
                                    </tr>

                                    <tr>
                                        <td style="padding:5px 0; width:110px; color:#5F766A; vertical-align:top;">Recurrence</td>
                                        <td style="padding:5px 0;">{{ $recurrenceLabel }}</td>
                                    </tr>
                                </table>
                            </div>

                            @if ($reminder->notes)
                                <div style="margin-bottom:20px;">
                                    <div style="font-size:12px; font-weight:700; text-transform:uppercase; letter-spacing:0.04em; color:#526C5F; margin-bottom:6px;">
                                        Notes
                                    </div>
                                    <div style="background-color:#FFFFFF; border-left:3px solid #B4F105; padding:8px 14px; font-size:14px; line-height:1.55; color:#2B4237; white-space:pre-line;">{{ $reminder->notes }}</div>
                                </div>
                            @endif

                            <!-- Calendar Invite Callout -->
                            <div style="background-color:#EFF7F2; border:1px dashed #9AB7A6; border-radius:10px; padding:12px 16px; margin-bottom:24px; font-size:13px; line-height:1.5; color:#1E3B2D;">
                                <strong>Calendar invite attached:</strong> Open or accept the attached <code>{{ $icsFilename }}</code> file to add this reminder directly to your calendar.
                            </div>

                            <!-- CTA -->
                            <table role="presentation" cellspacing="0" cellpadding="0" border="0">
                                <tr>
                                    <td style="border-radius:10px; background-color:#072F1F;">
                                        <a href="{{ $remindersUrl }}" style="display:inline-block; padding:12px 20px; font-size:14px; font-weight:600; color:#B4F105; text-decoration:none;">
                                            View Reminders in {{ $appName }}
                                        </a>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <!-- Footer -->
                    <tr>
                        <td style="background-color:#F8FAF9; border-top:1px solid #E6ECE8; padding:16px 28px; font-size:12px; color:#6C7E75;">
                            Sent by {{ $appName }} because Email Digest is enabled for this reminder.
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
