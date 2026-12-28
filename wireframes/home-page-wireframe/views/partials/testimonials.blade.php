<section class="home-testimonials" aria-labelledby="home-testimonials-title" data-home-testimonials data-home-testimonials-autoplay>
    <div class="home-testimonials__banner">
        <div class="home-shell">
            <h2 id="home-testimonials-title">What Our Clients Say</h2>
            <p>Trusted by industry leaders</p>

            <div class="home-testimonials__carousel">
                <button type="button" class="home-testimonials__arrow" data-home-testimonials-prev aria-label="Previous testimonials">
                    <i class="fa-solid fa-chevron-left" aria-hidden="true"></i>
                </button>

                <div class="home-testimonials__viewport" data-home-testimonials-viewport>
                    <div class="home-testimonials__track" data-home-testimonials-track>
                        @foreach ($content['testimonials'] as $testimonial)
                            <article class="home-testimonial" data-home-testimonial-card>
                                <div class="home-testimonial__card">
                                    <div class="home-testimonial__head">
                                        <div class="home-testimonial__avatar" aria-hidden="true">
                                            <i class="fa-solid fa-user"></i>
                                        </div>
                                        <div class="home-testimonial__meta">
                                            <strong>{{ $testimonial['name'] }}</strong>
                                            @if ($testimonial['rating'])
                                                <span class="home-testimonial__stars" aria-label="{{ $testimonial['rating'] }} out of 5 stars">{{ str_repeat('★', $testimonial['rating']) . str_repeat('☆', 5 - $testimonial['rating']) }}</span>
                                            @endif
                                            <span>&#64;{{ $testimonial['role'] }}</span>
                                        </div>
                                    </div>
                                    <blockquote class="home-testimonial__quote">“{{ $testimonial['quote'] }}”</blockquote>
                                </div>
                            </article>
                        @endforeach
                    </div>
                </div>

                <button type="button" class="home-testimonials__arrow" data-home-testimonials-next aria-label="Next testimonials">
                    <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
                </button>
            </div>

            <div class="home-testimonials__dots" role="group" aria-label="Testimonial pages" data-home-testimonials-dots></div>
        </div>
    </div>
</section>
