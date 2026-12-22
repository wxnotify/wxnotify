@extends('view-product.layout')

@section('title', 'Radar place files · WxNotify')

@section('head')
    <meta name="description" content="Free place files for GR2Analyst, GRLevel3 and Supercell-Wx: SPC convective outlooks, Mesoscale Discussions and watches.">
    <style>
        .place-file-url { font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, "Liberation Mono", monospace; word-break: break-all; }
    </style>
@endsection

@section('content')
    <h1 class="text-2xl font-bold mb-2">Radar place files</h1>
    <p class="mb-4">
        Draw the Storm Prediction Center's outlooks, Mesoscale Discussions and watches on the radar screen you already use.
        Add a URL below as a placefile in
        <a href="https://www.grlevelx.com/gr2analyst/" target="_blank" rel="noopener noreferrer" class="underline">GR2Analyst</a>,
        <a href="https://www.grlevelx.com/grlevel3/" target="_blank" rel="noopener noreferrer" class="underline">GRLevel3</a> or
        <a href="https://supercell-wx.readthedocs.io/" target="_blank" rel="noopener noreferrer" class="underline">Supercell Wx</a>.
        They are free and need no account.
    </p>

    <ul class="space-y-3">
        @foreach ($files as $name => $url)
            <li>
                <div class="font-semibold">
                    @switch($name)
                        @case('spc-day1') SPC convective outlook, Day 1 @break
                        @case('spc-day2') SPC convective outlook, Day 2 @break
                        @case('spc-day3') SPC convective outlook, Day 3 @break
                        @case('spc-day48') SPC convective outlook, Days 4-8 @break
                        @case('spc-md') SPC Mesoscale Discussions @break
                        @case('spc-watches') SPC Tornado and Severe Thunderstorm Watches @break
                    @endswitch
                </div>
                <div class="place-file-url">{{ $url }}</div>
            </li>
        @endforeach
    </ul>

    <p class="mt-6">
        Subscribers can also get a private placefile of their saved places, and another of their live position, from the Place Files page of their dashboard.
    </p>
@endsection
