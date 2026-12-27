@extends('policy')

@section('title', 'Terms of use')
@section('description', 'Terms of use for clearedtowork.ca and each company training portal.')
@section('canonical', route('terms'))

@section('content')
    <h1>Terms of use</h1>
    <p class="policy-date">Last updated: 25 December 2026</p>
    <p>These terms apply to clearedtowork.ca and to each company training portal. ClearedToWork is operated by Cleared to Work, an Ontario company, Elmira, ON N3B 1V7. In these terms, "we" means that operator.</p>
    <p>By using the site, sending an enquiry, starting a company portal, or signing in, you agree to these terms. If you do not agree, do not use the site.</p>

    <h2>The service</h2>
    <p>ClearedToWork is a shared training site. Each client company gets its own portal, with its own logo and colours after login. The public site and the login page use ClearedToWork's colours.</p>
    <p>The portal can hold learning paths made of SCORM packages, text lessons, video links, and links to training on other sites. An employee completes assigned lessons, and the company keeps the training record.</p>
    <p>ClearedToWork is a record and training tool. It does not replace workplace-specific instruction, supervision, or any duty a company has under health and safety law.</p>

    <h2>Accounts</h2>
    <p>A company can start a portal from the public signup page. New companies start with a free trial. Employee accounts are created by invitation. A company admin or the platform owner invites people to that company. An invited person sets a password from a private link.</p>
    <p>You must give a real name and an email you can use. You must keep your password private. Tell the company admin or us if you think someone else used your account.</p>

    <h2>Companies and seats</h2>
    <p>A client company is responsible for:</p>
    <ul>
        <li>who it invites</li>
        <li>which lessons and paths it assigns</li>
        <li>the content of its own lessons and links</li>
        <li>checking certificates it asks employees to upload</li>
        <li>using training records in line with its own legal duties</li>
        <li>exporting any records it must keep before a subscription is cancelled</li>
    </ul>
    <p>A seat belongs to one person. A company cannot move a seat to someone else by changing that person's email. Only the platform owner can correct an email, and that change is logged.</p>
    <p>A company admin can deactivate a person. Deactivating a person does not erase the training records while the subscription is active.</p>
    <p>One company cannot see or change another company's portal, people, lessons, records, or branding.</p>

    <h2>Employee use</h2>
    <p>An employee may use the portal to complete assigned training, upload a certificate when asked, download their own proof, and choose whether to receive training texts from that company.</p>
    <p>An employee must not share sign-in details, mark a lesson complete when the work was not done, or upload a certificate that is not theirs.</p>
    <p>When the signed agreement is in use, the employee will be asked to read it, type their name, and sign after the other items in the path are done. The record keeps the exact wording that was signed.</p>

    <h2>Acceptable use</h2>
    <p>You must not:</p>
    <ul>
        <li>try to enter another company's portal or records</li>
        <li>try to break, overload, or probe the site</li>
        <li>upload malware or a file that is not a certificate, logo, course package, or other file the portal asks for</li>
        <li>use the site to send spam or unlawful content</li>
        <li>copy the site or use it to build a competing service, except as the law allows</li>
    </ul>
    <p>We may suspend an account or a company portal if these terms are broken, or if we need to protect the site or other companies.</p>

    <h2>Company content</h2>
    <p>A company keeps ownership of its logo, lesson text, course packages, and uploaded certificates. The company gives us permission to store and show that material as needed to run its portal.</p>
    <p>The company confirms it has the right to use the lessons, videos, links, and files it adds. We are not responsible for training that happens on another site.</p>

    <h2>Fees</h2>
    <p>The standard fees are $795 CAD a year for each company portal, plus $25 CAD once for each employee seat. Company admins do not use a seat. A deactivated person keeps their paid seat. Some companies may have a different fee agreed in writing.</p>

    <h2>Texts and email</h2>
    <p>Training emails may be sent when a path is assigned, and as a reminder before a due date. Training texts are sent only after the person agrees, and stop when the person stops them.</p>
    <p>Until a text provider is chosen, the site may record the text that would have been sent, without sending a real text.</p>

    <h2>Privacy</h2>
    <p>Our <a href="{{ route('privacy') }}">privacy policy</a> explains how personal information is handled. It is part of how the site is run.</p>

    <h2>Availability</h2>
    <p>We aim to keep the site available, but we do not promise that it will be uninterrupted or error-free. We may change or pause parts of the site for maintenance or security.</p>

    <h2>Records</h2>
    <p>Training records are kept so a company can show who completed which training, and when. Completed records are not edited. A later correction is added as a new record where the site allows it.</p>
    <p>We keep a company's records for as long as that company pays its subscription. Each company is responsible for deciding how long it must keep training records. Ontario advises keeping awareness training records at least six months after a person leaves.</p>
    <p>When a subscription is cancelled, we remove that company's personal information from the server within 7 business days. After that, we may keep anonymized information that does not include personal information and cannot identify a person or a company.</p>

    <h2>Ending use</h2>
    <p>A company may stop using ClearedToWork by cancelling its subscription or contacting us. When the subscription is cancelled, that company's personal information is removed from the server within 7 business days. A company that needs its records after that should export them before the subscription ends.</p>
    <p>We may end or suspend access if these terms are broken, if fees that were agreed are unpaid, or if we stop offering the service.</p>

    <h2>Disclaimer</h2>
    <p>The site is provided as a training and record tool. To the extent the law allows, we are not liable for a company's training choices, for work done on another site, or for a person's use of the portal beyond our reasonable control.</p>
    <p>Nothing in these terms limits liability that the law does not allow to be limited.</p>

    <h2>Governing law</h2>
    <p>These terms are governed by the laws of Ontario and the federal laws of Canada that apply there.</p>

    <h2>Changes</h2>
    <p>If we change these terms, we will update the date at the top. Continued use after a change means the updated terms apply, once the updated terms have been published.</p>

    <h2>Contact</h2>
    <p>Cleared to Work<br>Elmira, ON N3B 1V7<br><a href="mailto:hello@clearedtowork.ca">hello@clearedtowork.ca</a></p>
@endsection
