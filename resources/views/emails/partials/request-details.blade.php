<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border: 1px solid #e5e9f2; border-radius: 8px; margin-bottom: 20px;">
    <tr>
        <td style="padding: 10px 14px; background: #f7f9fd; width: 140px; color: #6b7280; font-size: 13px;">Nhân viên</td>
        <td style="padding: 10px 14px; font-size: 14px;">
            {{ $requestable->user?->name }}
            @if ($requestable->user?->employee_code)
                ({{ $requestable->user->employee_code }})
            @endif
        </td>
    </tr>
    <tr>
        <td style="padding: 10px 14px; background: #f7f9fd; color: #6b7280; font-size: 13px;">Phòng ban</td>
        <td style="padding: 10px 14px; font-size: 14px;">{{ $requestable->user?->department?->name ?? '—' }}</td>
    </tr>

    @if ($isLeave)
        @php
            $emailCategory = $requestable->leaveType?->category ?: 'leave';
            $emailSingleDay = in_array($emailCategory, ['late_early', 'forgot_attendance'], true);
        @endphp
        <tr>
            <td style="padding: 10px 14px; background: #f7f9fd; color: #6b7280; font-size: 13px;">Loại đơn</td>
            <td style="padding: 10px 14px; font-size: 14px;">{{ $requestable->leaveType?->name ?? '—' }} ({{ $requestable->leaveType?->categoryLabel() }})</td>
        </tr>
        <tr>
            <td style="padding: 10px 14px; background: #f7f9fd; color: #6b7280; font-size: 13px;">{{ $emailSingleDay ? 'Ngày' : 'Thời gian' }}</td>
            <td style="padding: 10px 14px; font-size: 14px;">
                {{ vn_date($requestable->start_date) }}
                @if (! $emailSingleDay && $requestable->start_date?->ne($requestable->end_date))
                    – {{ vn_date($requestable->end_date) }}
                @endif
            </td>
        </tr>
        @if ($emailCategory === 'leave')
            <tr>
                <td style="padding: 10px 14px; background: #f7f9fd; color: #6b7280; font-size: 13px;">Số ngày</td>
                <td style="padding: 10px 14px; font-size: 14px;">
                    {{ days_label($requestable->total_days) }} ({{ working_day_label($requestable->day_type) }})
                </td>
            </tr>
        @elseif ($emailCategory === 'late_early')
            <tr>
                <td style="padding: 10px 14px; background: #f7f9fd; color: #6b7280; font-size: 13px;">Khung giờ</td>
                <td style="padding: 10px 14px; font-size: 14px;">
                    {{ $requestable->start_time ? substr($requestable->start_time, 0, 5) : '—' }}
                    – {{ $requestable->end_time ? substr($requestable->end_time, 0, 5) : '—' }}
                    ({{ minutes_label($requestable->duration_minutes) }})
                </td>
            </tr>
        @elseif ($emailCategory === 'business_trip')
            <tr>
                <td style="padding: 10px 14px; background: #f7f9fd; color: #6b7280; font-size: 13px;">Số ngày công tác</td>
                <td style="padding: 10px 14px; font-size: 14px;">
                    {{ days_label($requestable->total_days) }} ({{ working_day_label($requestable->day_type) }})
                </td>
            </tr>
            <tr>
                <td style="padding: 10px 14px; background: #f7f9fd; color: #6b7280; font-size: 13px;">Nơi công tác</td>
                <td style="padding: 10px 14px; font-size: 14px;">{{ $requestable->destination ?: '—' }}</td>
            </tr>
        @elseif ($emailCategory === 'forgot_attendance')
            <tr>
                <td style="padding: 10px 14px; background: #f7f9fd; color: #6b7280; font-size: 13px;">Chấm công</td>
                <td style="padding: 10px 14px; font-size: 14px;">
                    {{ attendance_side_label($requestable->attendance_side) }}
                    @if (in_array($requestable->attendance_side, ['in', 'both'], true))
                        · Vào {{ $requestable->start_time ? substr($requestable->start_time, 0, 5) : '—' }}
                    @endif
                    @if (in_array($requestable->attendance_side, ['out', 'both'], true))
                        · Ra {{ $requestable->end_time ? substr($requestable->end_time, 0, 5) : '—' }}
                    @endif
                </td>
            </tr>
        @endif
    @else
        <tr>
            <td style="padding: 10px 14px; background: #f7f9fd; color: #6b7280; font-size: 13px;">Ngày OT</td>
            <td style="padding: 10px 14px; font-size: 14px;">{{ vn_date($requestable->ot_date) }}</td>
        </tr>
        <tr>
            <td style="padding: 10px 14px; background: #f7f9fd; color: #6b7280; font-size: 13px;">Khung giờ</td>
            <td style="padding: 10px 14px; font-size: 14px;">
                {{ substr((string) $requestable->start_time, 0, 5) }} – {{ substr((string) $requestable->end_time, 0, 5) }}
            </td>
        </tr>
        <tr>
            <td style="padding: 10px 14px; background: #f7f9fd; color: #6b7280; font-size: 13px;">Số giờ</td>
            <td style="padding: 10px 14px; font-size: 14px;">
                {{ hours_label($requestable->hours) }}
                · x{{ rtrim(rtrim(number_format((float) $requestable->multiplier, 1, ',', '.'), '0'), ',') }}
            </td>
        </tr>
        <tr>
            <td style="padding: 10px 14px; background: #f7f9fd; color: #6b7280; font-size: 13px;">Loại OT</td>
            <td style="padding: 10px 14px; font-size: 14px;">{{ ot_type_meta($requestable->ot_type)['label'] }}</td>
        </tr>
        @if ($requestable->project)
            <tr>
                <td style="padding: 10px 14px; background: #f7f9fd; color: #6b7280; font-size: 13px;">Dự án</td>
                <td style="padding: 10px 14px; font-size: 14px;">{{ $requestable->project }}</td>
            </tr>
        @endif
    @endif

    <tr>
        <td style="padding: 10px 14px; background: #f7f9fd; color: #6b7280; font-size: 13px; vertical-align: top;">Lý do</td>
        <td style="padding: 10px 14px; font-size: 14px; line-height: 1.5;">{{ $requestable->reason }}</td>
    </tr>
</table>
