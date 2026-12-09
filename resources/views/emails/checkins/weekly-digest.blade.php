<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Weekly Check-Ins List</title>
</head>
<body style="margin:0; padding:0; background-color:#F4F6F5; font-family:-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; color:#10251C;">
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color:#F4F6F5; padding:28px 16px;">
        <tr>
            <td align="center">
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="max-width:640px; background-color:#FFFFFF; border-radius:16px; overflow:hidden; border:1px solid #DCE5DF;">
                    <!-- Header -->
                    <tr>
                        <td style="background-color:#072F1F; padding:24px 28px;">
                            <span style="display:inline-block; background-color:#B4F105; color:#072F1F; font-size:11px; font-weight:700; letter-spacing:0.06em; text-transform:uppercase; padding:4px 10px; border-radius:999px;">
                                Weekly Check-Ins
                            </span>
                            <h1 style="margin:12px 0 4px 0; font-size:20px; line-height:1.3; font-weight:700; color:#FFFFFF;">
                                This Week's Keep-in-Touch List
                            </h1>
                            <p style="margin:0; font-size:13px; color:#C4D9CE;">
                                {{ $weekRangeLabel }} · {{ $totalCount }} {{ $totalCount === 1 ? 'contact' : 'contacts' }} to connect with
                            </p>
                        </td>
                    </tr>

                    <!-- Body -->
                    <tr>
                        <td style="padding:28px;">
                            <p style="margin:0 0 18px 0; font-size:14px; line-height:1.5; color:#485E53;">
                                Hi {{ $ownerName }}, here are your check-ins scheduled for this week (plus any overdue contacts):
                            </p>

                            @if (count($overdueItems) > 0)
                                <div style="font-size:12px; font-weight:700; text-transform:uppercase; letter-spacing:0.05em; color:#B42318; margin:0 0 10px 0;">
                                    Overdue ({{ count($overdueItems) }})
                                </div>
                                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin-bottom:22px; border:1px solid #F3D0CD; border-radius:12px; overflow:hidden;">
                                    @foreach ($overdueItems as $item)
                                        @php
                                            $circles = collect($item['circles'] ?? [])->pluck('name')->implode(', ');
                                            $role = collect([$item['job_title'] ?? null, $item['company'] ?? null])->filter()->implode(' · ');
                                            $timeFormatted = \Illuminate\Support\Carbon::createFromFormat('H:i', $item['effective_checkin_time'] ?? '10:00')->format('g:i A');
                                        @endphp
                                        <tr>
                                            <td style="padding:12px 16px; background-color:#FFF9F9; border-bottom:1px solid #F3E2E0;">
                                                <div style="font-size:15px; font-weight:700; color:#072F1F;">
                                                    {{ $item['full_name'] }}
                                                    <span style="display:inline-block; margin-left:6px; background-color:#FEE4E2; color:#B42318; font-size:11px; font-weight:600; padding:2px 8px; border-radius:999px;">
                                                        {{ $item['status_label'] }}
                                                    </span>
                                                </div>
                                                @if ($role !== '' || $circles !== '')
                                                    <div style="font-size:12px; color:#5F766A; margin-top:3px;">
                                                        {{ collect([$circles, $role])->filter()->implode(' · ') }}
                                                    </div>
                                                @endif
                                                <div style="font-size:12px; color:#485E53; margin-top:5px;">
                                                    Due: <strong>{{ $item['next_checkin_label'] }}</strong> at {{ $timeFormatted }}
                                                    @if (!empty($item['cadence_days']))
                                                        · Every {{ $item['cadence_days'] }}d
                                                    @endif
                                                    · Last contacted: {{ $item['last_contacted_label'] ?? 'Never' }}
                                                </div>
                                            </td>
                                        </tr>
                                    @endforeach
                                </table>
                            @endif

                            @if (count($upcomingItems) > 0)
                                <div style="font-size:12px; font-weight:700; text-transform:uppercase; letter-spacing:0.05em; color:#072F1F; margin:0 0 10px 0;">
                                    Due This Week ({{ count($upcomingItems) }})
                                </div>
                                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin-bottom:24px; border:1px solid #E1EAE4; border-radius:12px; overflow:hidden;">
                                    @foreach ($upcomingItems as $item)
                                        @php
                                            $circles = collect($item['circles'] ?? [])->pluck('name')->implode(', ');
                                            $role = collect([$item['job_title'] ?? null, $item['company'] ?? null])->filter()->implode(' · ');
                                            $timeFormatted = \Illuminate\Support\Carbon::createFromFormat('H:i', $item['effective_checkin_time'] ?? '10:00')->format('g:i A');
                                        @endphp
                                        <tr>
                                            <td style="padding:12px 16px; background-color:#F7FAF8; border-bottom:1px solid #E6ECE8;">
                                                <div style="font-size:15px; font-weight:700; color:#072F1F;">
                                                    {{ $item['full_name'] }}
                                                    <span style="display:inline-block; margin-left:6px; background-color:#E7F4EC; color:#072F1F; font-size:11px; font-weight:600; padding:2px 8px; border-radius:999px;">
                                                        {{ $item['status_label'] }}
                                                    </span>
                                                </div>
                                                @if ($role !== '' || $circles !== '')
                                                    <div style="font-size:12px; color:#5F766A; margin-top:3px;">
                                                        {{ collect([$circles, $role])->filter()->implode(' · ') }}
                                                    </div>
                                                @endif
                                                <div style="font-size:12px; color:#485E53; margin-top:5px;">
                                                    Scheduled: <strong>{{ $item['next_checkin_label'] }}</strong> at {{ $timeFormatted }}
                                                    @if (!empty($item['cadence_days']))
                                                        · Every {{ $item['cadence_days'] }}d
                                                    @endif
                                                    · Last contacted: {{ $item['last_contacted_label'] ?? 'Never' }}
                                                </div>
                                            </td>
                                        </tr>
                                    @endforeach
                                </table>
                            @endif

                            <!-- CTA -->
                            <table role="presentation" cellspacing="0" cellpadding="0" border="0">
                                <tr>
                                    <td style="border-radius:10px; background-color:#072F1F;">
                                        <a href="{{ $reconnectUrl }}" style="display:inline-block; padding:12px 20px; font-size:14px; font-weight:600; color:#B4F105; text-decoration:none;">
                                            Open Reconnect Queue in {{ $appName }}
                                        </a>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <!-- Footer -->
                    <tr>
                        <td style="background-color:#F8FAF9; border-top:1px solid #E6ECE8; padding:16px 28px; font-size:12px; color:#6C7E75;">
                            You will also receive individual check-in reminders on each due day, 1 hour before, and 15 minutes before.
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>

