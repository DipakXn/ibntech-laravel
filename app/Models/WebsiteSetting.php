<?php

namespace App\Models;

use App\Services\WebsiteSettingService;
use App\Support\Singleton\SingletonRow;
use Illuminate\Database\Eloquent\Model;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

class WebsiteSetting extends Model implements HasMedia
{
    use InteractsWithMedia;

    public const SINGLETON_KEY = 'default';

    protected static function booted(): void
    {
        static::saving(function (WebsiteSetting $settings): void {
            $actor = auth()->user();

            if ($actor instanceof User && ! $actor->isAdministrator()) {
                foreach (['custom_head_code', 'custom_body_end_code'] as $attribute) {
                    if ($settings->isDirty($attribute)) {
                        $settings->{$attribute} = $settings->getOriginal($attribute);
                    }
                }
            }
        });
    }

    protected $fillable = [
        'singleton_key',
        'site_name',
        'organization_name',
        'tagline',
        'default_meta_title',
        'default_meta_description',
        'default_meta_keywords',
        'default_locale',
        'og_site_name',
        'og_type',
        'og_locale',
        'og_image_alt',
        'twitter_card_type',
        'twitter_site',
        'twitter_creator',
        'robots_index',
        'robots_follow',
        'robots_max_snippet',
        'robots_max_image_preview',
        'custom_meta_robots',
        'robots_txt',
        'sitemap_enabled',
        'sitemap_include_lastmod',
        'sitemap_include_changefreq',
        'sitemap_include_priority',
        'sitemap_add_to_robots',
        'sitemap_cache_ttl',
        'sitemap_types',
        'sitemap_custom_urls',
        'contact_email',
        'form_notification_to',
        'header_phones',
        'offices',
        'social_facebook',
        'social_linkedin',
        'social_twitter',
        'social_instagram',
        'social_youtube',
        'google_analytics_id',
        'google_tag_manager_id',
        'google_site_verification',
        'bing_site_verification',
        'custom_head_code',
        'custom_body_end_code',
        'maintenance_enabled',
        'maintenance_bypass_secret',
    ];

    protected function casts(): array
    {
        return [
            'header_phones' => 'array',
            'offices' => 'array',
            'sitemap_enabled' => 'boolean',
            'sitemap_include_lastmod' => 'boolean',
            'sitemap_include_changefreq' => 'boolean',
            'sitemap_include_priority' => 'boolean',
            'sitemap_add_to_robots' => 'boolean',
            'sitemap_cache_ttl' => 'integer',
            'sitemap_types' => 'array',
            'sitemap_custom_urls' => 'array',
            'maintenance_enabled' => 'boolean',
        ];
    }

    public static function singleton(): self
    {
        /** @var self $settings */
        $settings = SingletonRow::firstOrCreate(
            self::class,
            app(WebsiteSettingService::class)->defaultAttributes(),
        );

        return $settings;
    }

    public function registerMediaCollections(): void
    {
        $this
            ->addMediaCollection('site_logo')
            ->useDisk((string) config('media-library.disk_name', 'media'))
            ->singleFile();

        $this
            ->addMediaCollection('site_logo_dark')
            ->useDisk((string) config('media-library.disk_name', 'media'))
            ->singleFile();

        $this
            ->addMediaCollection('favicon')
            ->useDisk((string) config('media-library.disk_name', 'media'))
            ->singleFile();

        $this
            ->addMediaCollection('apple_touch_icon')
            ->useDisk((string) config('media-library.disk_name', 'media'))
            ->singleFile();

        $this
            ->addMediaCollection('default_og_image')
            ->useDisk((string) config('media-library.disk_name', 'media'))
            ->singleFile();
    }

    public function mediaUrl(string $collection): ?string
    {
        $url = $this->getFirstMediaUrl($collection);

        return $url !== '' ? $url : null;
    }

    public function logoUrl(): ?string
    {
        return $this->mediaUrl('site_logo');
    }

    public function logoDarkUrl(): ?string
    {
        return $this->mediaUrl('site_logo_dark');
    }

    public function faviconUrl(): ?string
    {
        return $this->mediaUrl('favicon');
    }

    public function appleTouchIconUrl(): ?string
    {
        return $this->mediaUrl('apple_touch_icon');
    }

    public function defaultOgImageUrl(): ?string
    {
        return $this->mediaUrl('default_og_image');
    }

    public function robotsMetaString(): string
    {
        if (! empty($this->custom_meta_robots)) {
            return $this->custom_meta_robots;
        }

        $parts = [
            $this->robots_index ?: 'index',
            $this->robots_follow ?: 'follow',
        ];

        if ($this->robots_max_snippet !== null && $this->robots_max_snippet !== '') {
            $parts[] = 'max-snippet:'.$this->robots_max_snippet;
        }

        if (! empty($this->robots_max_image_preview)) {
            $parts[] = 'max-image-preview:'.$this->robots_max_image_preview;
        }

        return implode(', ', $parts);
    }

    /**
     * @return array<string, string>
     */
    public function socialLinks(): array
    {
        return array_filter([
            'facebook' => $this->social_facebook,
            'linkedin' => $this->social_linkedin,
            'twitter' => $this->social_twitter,
            'instagram' => $this->social_instagram,
            'youtube' => $this->social_youtube,
        ]);
    }
}
