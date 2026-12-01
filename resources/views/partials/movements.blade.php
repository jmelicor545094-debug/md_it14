@php($max = max(1, max(array_column($movements, 'received')), max(array_column($movements, 'issued'))))
<div class="chart">
    <div class="bars">
        @foreach($movements as $day)
            <div class="day">
                <div class="bar-pair" role="img" aria-label="{{ $day['date'] }}. Received {{ $day['received'] }}, issued {{ $day['issued'] }}.">
                    <span title="Received {{ $day['received'] }}" class="bar" style="--height:{{ round($day['received'] / $max * 100) }}%"></span>
                    <span title="Issued {{ $day['issued'] }}" class="bar out" style="--height:{{ round($day['issued'] / $max * 100) }}%"></span>
                </div>
                <small title="{{ $day['date'] }}">{{ $day['label'] }}</small>
            </div>
        @endforeach
    </div>
    <div class="key"><span><i></i>Received</span><span><i class="out"></i>Issued</span></div>
</div>
