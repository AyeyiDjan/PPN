<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $heading }}</title>
</head>
<body style="margin:0; padding:0; background-color:#F4F6F5; font-family:-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; color:#10251C;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color:#F4F6F5; padding:28px 16px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="max-width:600px; background-color:#FFFFFF; border-radius:16px; overflow:hidden; border:1px solid #DCE5DF;">
                    <!-- Header -->
                    <tr>
                        <td style="background-color:#072F1F; padding:24px 28px;">
                            <span style="display:inline-block; background-color:#B4F105; color:#072F1F; font-size:11px; font-weight:700; letter-spacing:0.06em; text-transform:uppercase; padding:4px 10px; border-radius:999px;">
                                {{ $badge }}
                            </span>
                            <h1 style="margin:12px 0 4px 0; font-size:20px; line-height:1.3; font-weight:700; color:#FFFFFF;">
                                {{ $heading }}
                            </h1>
                            <p style="margin:0; font-size:13px; color:#C4D9CE;">
                                {{ $appName }} · Keep-in-Touch Check-In
                            </p>
                        </td>
                    </tr>

                    <!-- Body -->
                    <tr>
                        <td style="padding:28px;">
                            <p style="margin:0 0 18px 0; font-size:14px; line-height:1.5; color:#485E53;">
                                Hi {{ $ownerName }},
                            </p>

                            <div style="background-color:#F7FAF8; border:1px solid #E1EAE4; border-radius:12px; padding:18px 20px; margin-bottom:20px;">
                                <div style="font-size:18px; font-weight:700; color:#072F1F; line-height:1.35; margin-bottom:12px;">
                                    Check in with {{ $contact->full_name }}
                                </div>

                                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="font-size:14px; color:#1E362B;">
                                    @if ($contact->job_title || $contact->company)
                                        <tr>
                                            <td style="padding:5px 0; width:125px; color:#5F766A; vertical-align:top;">Role</td>
                                            <td style="padding:5px 0;">{{ collect([$contact->job_title, $contact->company])->filter()->implode(' · ') }}</td>
                                        </tr>
                                    @endif

                                    @if (!empty($queueItem['circles']))
                                        <tr>
                                            <td style="padding:5px 0; width:125px; color:#5F766A; vertical-align:top;">Circles</td>
                                            <td style="padding:5px 0;">{{ collect($queueItem['circles'])->pluck('name')->implode(', ') }}</td>
                                        </tr>
                                    @endif

                                    <tr>
                                        <td style="padding:5px 0; width:125px; color:#5F766A; vertical-align:top;">Scheduled</td>
                                        <td style="padding:5px 0; font-weight:600;">{{ $checkinDateLabel }} at {{ $checkinTimeLabel }}</td>
                                    </tr>

                                    @if (!empty($queueItem['cadence_days']))
                                        <tr>
                                            <td style="padding:5px 0; width:125px; color:#5F766A; vertical-align:top;">Cadence</td>
                                            <td style="padding:5px 0;">Every {{ $queueItem['cadence_days'] }} days</td>
                                        </tr>
                                    @endif

                                    <tr>
                                        <td style="padding:5px 0; width:125px; color:#5F766A; vertical-align:top;">Last Contacted</td>
                                        <td style="padding:5px 0;">{{ $queueItem['last_contacted_label'] ?? 'Never' }}</td>
                                    </tr>

                                    @php
                                        $primaryPhone = $contact->phones->firstWhere('is_primary', true) ?? $contact->phones->first();
                                        $primaryEmail = $contact->emails->firstWhere('is_primary', true) ?? $contact->emails->first();
                                    @endphp
                                    @if ($primaryPhone && trim((string) $primaryPhone->number) !== '')
                                        <tr>
                                            <td style="padding:5px 0; width:125px; color:#5F766A; vertical-align:top;">Phone</td>
                                            <td style="padding:5px 0;">{{ $primaryPhone->number }}</td>
                                        </tr>
                                    @endif
                                    @if ($primaryEmail && trim((string) $primaryEmail->address) !== '')
                                        <tr>
                                            <td style="padding:5px 0; width:125px; color:#5F766A; vertical-align:top;">Email</td>
                                            <td style="padding:5px 0;">{{ $primaryEmail->address }}</td>
                                        </tr>
                                    @endif
                                </table>
                            </div>

                            <!-- Calendar Invite Callout -->
                            <div style="background-color:#EFF7F2; border:1px dashed #9AB7A6; border-radius:10px; padding:12px 16px; margin-bottom:24px; font-size:13px; line-height:1.5; color:#1E3B2D;">
                                <strong>Calendar invite attached:</strong> Open or accept the attached <code>{{ $icsFilename }}</code> file to add this check-in directly to your calendar.
                            </div>

                            <!-- CTA -->
                            <table role="presentation" cellspacing="0" cellpadding="0" border="0">
                                <tr>
                                    <td style="border-radius:10px; background-color:#072F1F;">
                                        <a href="{{ $reconnectUrl }}" style="display:inline-block; padding:12px 20px; font-size:14px; font-weight:600; color:#B4F105; text-decoration:none;">
                                            Log Check-In in {{ $appName }}
                                        </a>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <!-- Footer -->
                    <tr>
                        <td style="background-color:#F8FAF9; border-top:1px solid #E6ECE8; padding:16px 28px; font-size:12px; color:#6C7E75;">
                            Sent by {{ $appName }} Keep-in-Touch Check-Ins.
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>

