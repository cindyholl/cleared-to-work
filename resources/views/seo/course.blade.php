<article class="public-fallback">
    <p><a href="{{ route('home') }}">ClearedToWork</a></p>
    <h1>{{ $course['title'] }}</h1>
    <p>{{ $description }}</p>
    @if (! empty($course['comingSoon']))
        <p>Coming soon.</p>
    @endif
    @foreach ($course['experience'] ?? [] as $line)
        @if (is_string($line) && $line !== '')
            <p>{{ $line }}</p>
        @endif
    @endforeach
    @if (! empty($course['objectives']) && is_array($course['objectives']))
        <h2>Course objectives</h2>
        @if (! empty($course['objectivesIntro']))
            <p>{{ $course['objectivesIntro'] }}</p>
        @endif
        <ol>
            @foreach ($course['objectives'] as $objective)
                @if (is_string($objective) && $objective !== '')
                    <li>{{ $objective }}</li>
                @endif
            @endforeach
        </ol>
    @endif
    @if (! empty($course['objectivesClose']))
        <p>{{ $course['objectivesClose'] }}</p>
    @else
        <p>Employers can still add their own workplace details to this training.</p>
    @endif
    @if (! empty($course['outline']) && is_array($course['outline']))
        <h2>Course outline</h2>
        @if (! empty($course['outlineLead']))
            <p>{{ $course['outlineLead'] }}</p>
        @endif
        @foreach ($course['outline'] as $part)
            @if (is_array($part))
                <h3>{{ $part['title'] ?? '' }}</h3>
                @if (! empty($part['story']))
                    <p>{{ $part['story'] }}</p>
                @endif
                @if (! empty($part['point']))
                    <p>{{ $part['point'] }}</p>
                @endif
                <ul>
                    @foreach ($part['lessons'] ?? [] as $lesson)
                        @if (is_array($lesson))
                            <li>{{ $lesson['title'] ?? '' }}@if (! empty($lesson['kind'])) ({{ $lesson['kind'] }})@endif</li>
                        @endif
                    @endforeach
                </ul>
            @endif
        @endforeach
    @endif
    <p><a href="{{ route('home') }}#training">Back to the included training</a></p>
</article>
