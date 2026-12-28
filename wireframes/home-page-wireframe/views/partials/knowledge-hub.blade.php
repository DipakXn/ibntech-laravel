@php
    $rows = [
        [
            'title' => 'Case Studies',
            'text' => 'Proven success stories from industry leaders',
            'featured' => 'Featured: Digital Transformation for modern enterprises',
            'path' => '/case-study/',
            'tone' => 'violet',
            'icon' => 'fa-briefcase',
            'cta' => 'Explore Case Studies',
            'latestTitle' => 'Cloud Optimization & Database Modernization with AWS RDS',
            'latestText' => 'Cloud Optimization & Database Modernization with AWS RDS',
            'latestPath' => '/case-study/cloud-optimization-database-modernization-with-aws-rds/',
            'latestCta' => 'Read Case Study →',
        ],
        [
            'title' => 'Whitepapers',
            'text' => 'Deep dives into emerging tech and strategy',
            'featured' => 'Featured: In-depth research and industry insights',
            'path' => '/whitepapers/',
            'tone' => 'green',
            'icon' => 'fa-file-lines',
            'cta' => 'Explore Whitepapers',
            'latestTitle' => 'White Paper Test',
            'latestText' => 'Content BuilderAdd reusable blocks, then drag them into order. Use HTML Code to paste markup, preview it, and convert it...',
            'latestPath' => '/whitepapers/white-paper-test/',
            'latestCta' => 'Read Whitepaper →',
        ],
        [
            'title' => 'eBooks',
            'text' => 'Practical guides for real-world execution',
            'featured' => 'Featured: Zero Trust Architecture Made Simple',
            'path' => '/ebook/',
            'tone' => 'green',
            'icon' => 'fa-book-open',
            'cta' => 'Explore eBooks',
            'latestTitle' => 'Step-by-Step Approach to Year-End Bookkeeping and Tax Preparation',
            'latestText' => 'E-Book: The Ultimate Tax Season Guide Prepare for tax season with confidence by transforming disorganized financial reco...',
            'latestPath' => '/ebook/step-by-step-approach-to-year-end-bookkeeping-and-tax-preparation/',
            'latestCta' => 'Read eBook →',
        ],
    ];
@endphp

<section class="home-section home-section--lavender" aria-labelledby="home-knowledge-title">
    <div class="home-shell">
        <div class="text-center">
            <h2 id="home-knowledge-title" class="home-section-title">
                Knowledge <span class="accent">Hub</span>
            </h2>
            <p class="mt-2 text-lg italic text-[var(--home-green-dark)]">Insights &amp; Resources That Drive Innovation</p>
            <p class="home-section-lead mx-auto max-w-3xl">
                Stay future-ready with our expertly curated library of industry reports, strategic frameworks, and hands-on guides designed to accelerate your digital transformation journey.
            </p>
        </div>

        <div class="home-knowledge__rows">
            @foreach ($rows as $row)
                <div class="home-knowledge__row">
                    <article class="home-card home-resource-card">
                        <div class="home-resource-card__head home-resource-card__head--{{ $row['tone'] }}">
                            <i class="fa-solid {{ $row['icon'] }}" aria-hidden="true"></i>
                            {{ $row['title'] }}
                        </div>
                        <div class="home-resource-card__body">
                            <p>{{ $row['text'] }}</p>
                            <p class="mt-2 text-sm font-semibold text-[var(--home-navy)]">{{ $row['featured'] }}</p>
                            <a href="{{ $siteUrl . $row['path'] }}" class="home-btn home-btn--grad">{{ $row['cta'] }} →</a>
                        </div>
                    </article>

                    <article class="home-card home-featured-card">
                        <a href="{{ $siteUrl . $row['latestPath'] }}" class="home-featured-card__media">
                            <span class="sr-only">{{ $row['latestTitle'] }}</span>
                            <span class="home-featured-card__placeholder"><i class="fa-solid {{ $row['icon'] }}" aria-hidden="true"></i></span>
                        </a>
                        <div class="home-featured-card__body">
                            <h4>{{ $row['latestTitle'] }}</h4>
                            <p>{{ $row['latestText'] }}</p>
                            <a href="{{ $siteUrl . $row['latestPath'] }}" class="home-btn home-btn--outline-green wf-read-more">{{ $row['latestCta'] }}</a>
                        </div>
                    </article>
                </div>
            @endforeach
        </div>
    </div>
</section>
