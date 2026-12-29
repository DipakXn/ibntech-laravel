@php
    $appName = config('app.name', 'IBN Technologies');
@endphp

<x-emails.layout
    badge="Queue alert"
    title="Queue backlog threshold exceeded"
    subtitle="The scheduled queue monitor detected a backlog on {{ $connection }}:{{ $queue }}."
    preheader="Queue {{ $queue }} has {{ number_format($size) }} jobs (threshold {{ number_format($threshold) }})."
    :footer="'Operations alert from '.$appName.'.'"
>
    <x-slot:intro>
        Administrator queue monitor
    </x-slot:intro>

    <p style="color:#1f2937; font-size:15px; line-height:1.6; margin:0 0 1rem 0;">
        The database queue <strong>{{ $connection }}:{{ $queue }}</strong> currently has
        <strong>{{ number_format($size) }}</strong> job(s), which meets or exceeds the busy threshold of
        <strong>{{ number_format($threshold) }}</strong>.
    </p>

    <p style="color:#1f2937; font-size:15px; line-height:1.6; margin:0 0 1rem 0;">
        Confirm that queue workers are running and inspect failed jobs in the control panel.
    </p>

    <p style="color:#1f2937; font-size:15px; line-height:1.6; margin:0;">
        <a href="{{ $monitorUrl }}" style="color:#0b4f8a; font-weight:700;">Open Queue monitor</a>
    </p>
</x-emails.layout>