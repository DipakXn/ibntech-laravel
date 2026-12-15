<?php

namespace App\Services\Analytics;

final readonly class ResolvedPageView
{
    public function __construct(
        public string $visitorId,
        public string $visitedAt,
        public string $path,
        public ?string $contentType,
        public ?int $contentId,
        public ?string $referrerHost,
        public ?string $country,
        public ?string $device,
        public ?string $browser,
        public ?string $operatingSystem,
    ) {}

    public static function fromPending(PendingPageView $pending, TrackedContentResolver $content): self
    {
        $resolved = $content->resolve($pending->routeName, $pending->routeParameters);

        return new self(
            visitorId: $pending->visitorId,
            visitedAt: $pending->visitedAt->toIso8601String(),
            path: $pending->path,
            contentType: $resolved['content_type'],
            contentId: $resolved['content_id'],
            referrerHost: $pending->referrerHost,
            country: $pending->country,
            device: $pending->device,
            browser: $pending->browser,
            operatingSystem: $pending->operatingSystem,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toAttributes(): array
    {
        return [
            'visitor_id' => $this->visitorId,
            'visited_at' => $this->visitedAt,
            'path' => $this->path,
            'content_type' => $this->contentType,
            'content_id' => $this->contentId,
            'referrer_host' => $this->referrerHost,
            'country' => $this->country,
            'device' => $this->device,
            'browser' => $this->browser,
            'operating_system' => $this->operatingSystem,
        ];
    }
}