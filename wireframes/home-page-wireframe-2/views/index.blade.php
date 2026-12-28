<!DOCTYPE html>
<html lang="en-US">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>IBN Technologies — Digital Transformation Provider | Homepage Wireframe 2</title>
    <link rel="icon" href="data:,">
    <link rel="stylesheet" href="css/icons.css">
    <link rel="stylesheet" href="css/wireframe.css">
    <style>body { margin: 0; }</style>
    <script src="js/wireframe.js" defer></script>
</head>
<body id="top">
<div class="ibn-wireframe">
    <a class="skip-link" href="#main-content">Skip to main content</a>
    @include('partials.header')
    <main id="main-content" tabindex="-1">
        <div class="home-page">
            @include('partials.hero')
            @include('partials.leadership')
            @include('partials.client-logos')
            @include('partials.impact-metrics')
            @include('partials.testimonials')
            @include('partials.certifications')
            @include('partials.accreditations')
            @include('partials.services')
            @include('partials.ledgergenie')
            @include('partials.knowledge-hub')
            @include('partials.contact-cta')
        </div>
    </main>
    @include('partials.footer')

    <dialog class="wf-contact-dialog" id="wf-contact-dialog" aria-labelledby="wf-contact-dialog-title">
        <div class="wf-contact-dialog__head">
            <h2 id="wf-contact-dialog-title">Get In Touch</h2>
            <button type="button" class="wf-contact-dialog__close" data-close-dialog aria-label="Close contact form">&times;</button>
        </div>
        @include('partials.contact-form', ['formId' => 'modal-contact'])
    </dialog>
</div>
</body>
</html>
