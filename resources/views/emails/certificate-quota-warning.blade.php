@extends('emails.partials.payment-layout')

@section('title', $level >= 100 ? 'Your certificate quota is used up' : 'Your certificate quota is almost used up')

@section('body')
    @php($primary = \App\Support\Branding::primary())
    <p style="margin:0 0 16px;font-size:14px;">Hello {{ $user->name }},</p>

    <p style="margin:0 0 16px;font-size:14px;line-height:1.6;">
        You have generated <strong>{{ number_format($summary['used']) }} of {{ number_format($summary['limit']) }}</strong>
        certificates allowed for the period ending <strong>{{ $periodEnd }}</strong>.
        @if($level >= 100)
            No more certificates can be generated until the quota increases.
        @else
            {{ number_format($summary['remaining']) }} {{ \Illuminate\Support\Str::plural('certificate', $summary['remaining']) }} remain.
        @endif
    </p>

    <p style="margin:0 0 16px;font-size:14px;line-height:1.6;">
        Participants can still register. A certificate requested after the quota is used up is kept as
        <em>waiting for quota</em> and is generated and emailed automatically as soon as the quota increases.
        @if($summary['pending'] > 0)
            <strong>{{ number_format($summary['pending']) }}</strong> {{ \Illuminate\Support\Str::plural('certificate', $summary['pending']) }} are waiting now.
        @endif
    </p>

    <p style="margin:0 0 16px;text-align:center;">
        <a href="{{ $pricingUrl }}" style="display:inline-block;background-color:{{ $primary }};color:#ffffff;text-decoration:none;font-size:14px;font-weight:bold;padding:12px 24px;border-radius:6px;">Upgrade my package</a>
    </p>

    <p style="margin:0;font-size:13px;line-height:1.6;">
        To add certificates to your current package, contact the system administrator.
    </p>
@endsection
