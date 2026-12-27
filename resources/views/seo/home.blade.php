<article class="public-fallback">
    <p><a href="{{ route('home') }}">ClearedToWork</a></p>
    <h1>Cleared to work.</h1>
    <p>Safety training worth staying awake for.</p>
    <p>Online WHMIS and safety training for Ontario construction and trade teams. Your crew can listen on a phone, and you keep the record.</p>

    <h2>Ray doesn’t think he needs safety training.</h2>
    <p>Watch what happens when training sounds like real work. It takes one minute.</p>
    @if ($trainingOpen)
        <p><a href="{{ route('training.outline', 'worker-health-and-safety-awareness') }}">Hear a sample of worker health and safety awareness</a></p>
    @endif

    <h2>True stories, not slides</h2>
    <p>No onboarding program yet? Every company portal comes with the Ontario Starter Path, five online courses for new hires, including WHMIS basics. Your crew hears what happened, decides what they’d do, and answers a few short questions. They can read it instead if they prefer.</p>
    <ol>
        @foreach ($courses as $course)
            <li>
                <h3>{{ $course['title'] }}</h3>
                <p>{{ $course['text'] }} {{ $course['time'] }}.</p>
                @if ($trainingOpen)
                    <p><a href="{{ route('training.outline', $course['slug']) }}">View the {{ $course['title'] }} outline</a></p>
                @endif
            </li>
        @endforeach
    </ol>
    <h3>Supervisor health and safety awareness</h3>
    <p>Coming soon. For people who direct the work of others.</p>
    <p>These courses teach the general part. You add what’s specific to your own workplace, equipment, products and policies.</p>

    <h2>From first day to cleared to work</h2>
    <ol>
        <li>Set up your portal. Add your logo, your colours and any lessons you already have.</li>
        <li>Your crew trains. They listen, answer and sign on a phone, tablet or computer.</li>
        <li>You have the record. See who’s finished, with certificates and dates on file when somebody asks.</li>
    </ol>

    <h2>Everything a new hire needs, in one place</h2>
    <ul>
        <li>See where everyone stands. Who’s finished, who’s overdue and who hasn’t started, all on one screen.</li>
        <li>Add your own lessons. Mix in videos, written lessons, SCORM packages and links to other training sites.</li>
        <li>Keep a signed record. Each person signs an agreement at the end. Certificates and dates stay with their record.</li>
        <li>Make it yours. Your logo, your colours and your own web address.</li>
    </ul>

    <h2>Safety training should sound like the job</h2>
    <p>Hi, I’m Cindy. I build e-learning, and I think too much safety training gets clicked through and forgotten.</p>
    <p>Smaller construction and trade companies have to train their people too, often with nobody whose full-time job is training. I built ClearedToWork for them.</p>
    <p>Your crew gets real stories they can listen to on their phones. You get one place for your training, with a record of what each person finished.</p>

    <h2>One yearly fee, plus one fee per employee</h2>
    <p>Start with a 7 day free trial. You pay for each person once, no matter how many lessons they’re assigned.</p>
    <p>Company portal: $795 CAD per year. Employee seat: $25 CAD one time.</p>
    <p><a href="{{ route('signup.create') }}">Start a free trial</a></p>

    <h2>Got questions? We have answers</h2>
    @foreach ($faqs as $faq)
        <h3>{{ $faq['question'] }}</h3>
        <p>{{ $faq['answer'] }}</p>
    @endforeach

    <p><a href="mailto:hello@clearedtowork.ca">hello@clearedtowork.ca</a></p>
    <p>ClearedToWork is an independent company. It isn’t affiliated with or approved by the Government of Ontario or the WSIB.</p>
</article>
