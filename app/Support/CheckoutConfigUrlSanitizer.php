<?php

namespace App\Support;

final class CheckoutConfigUrlSanitizer
{
    /**
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    public static function sanitize(array $config): array
    {
        if (isset($config['support_button']) && is_array($config['support_button'])) {
            $url = $config['support_button']['url'] ?? null;
            $safe = SafeUrl::normalizeHttpUrl(is_string($url) ? $url : null);
            $config['support_button']['url'] = $safe ?? '#';
        }

        if (isset($config['reviews']) && is_array($config['reviews'])) {
            foreach ($config['reviews'] as $i => $review) {
                if (! is_array($review)) {
                    continue;
                }
                foreach (['photo', 'testimonial_image', 'image', 'avatar'] as $imgKey) {
                    if (! isset($review[$imgKey]) || ! is_string($review[$imgKey])) {
                        continue;
                    }
                    $safe = SafeUrl::normalizeHttpUrl($review[$imgKey]);
                    $config['reviews'][$i][$imgKey] = $safe ?? '';
                }
                if (isset($review['author']) && is_string($review['author'])) {
                    $config['reviews'][$i]['author'] = HtmlSanitizer::plainText($review['author'], 120);
                }
                if (isset($review['description']) && is_string($review['description'])) {
                    $config['reviews'][$i]['description'] = HtmlSanitizer::plainTextMultiline($review['description'], 2000);
                }
            }
        }

        if (isset($config['footer']) && is_array($config['footer'])) {
            foreach (['privacy_url', 'terms_url', 'refund_url'] as $urlKey) {
                if (! isset($config['footer'][$urlKey]) || ! is_string($config['footer'][$urlKey])) {
                    continue;
                }
                $safe = SafeUrl::normalizeHttpUrl($config['footer'][$urlKey]);
                $config['footer'][$urlKey] = $safe ?? '';
            }
        }

        if (isset($config['redirect_after_purchase']) && is_string($config['redirect_after_purchase'])) {
            $config['redirect_after_purchase'] = SafeUrl::normalizeCheckoutRedirect($config['redirect_after_purchase']) ?? '';
        }

        if (isset($config['deliverable_link']) && is_string($config['deliverable_link'])) {
            $config['deliverable_link'] = SafeUrl::normalizeCheckoutRedirect($config['deliverable_link']) ?? '';
        }

        if (isset($config['appearance']) && is_array($config['appearance'])) {
            foreach (['banners', 'side_banners'] as $bannerKey) {
                if (! isset($config['appearance'][$bannerKey]) || ! is_array($config['appearance'][$bannerKey])) {
                    continue;
                }
                $config['appearance'][$bannerKey] = self::sanitizeBannerList($config['appearance'][$bannerKey]);
            }
        }

        return $config;
    }

    /**
     * @param  array<int, mixed>  $banners
     * @return list<string|array{image: string, link: string, open_in_new_tab: bool}>
     */
    private static function sanitizeBannerList(array $banners): array
    {
        $out = [];
        foreach ($banners as $banner) {
            if (is_string($banner)) {
                $image = self::sanitizeBannerImage($banner);
                if ($image !== '') {
                    $out[] = $image;
                }
                continue;
            }
            if (! is_array($banner)) {
                continue;
            }
            $image = self::sanitizeBannerImage($banner['image'] ?? $banner['url'] ?? '');
            if ($image === '') {
                continue;
            }
            $rawLink = $banner['link'] ?? null;
            $out[] = [
                'image' => $image,
                'link' => SafeUrl::normalizeHttpUrl(is_string($rawLink) ? $rawLink : null) ?? '',
                'open_in_new_tab' => (bool) ($banner['open_in_new_tab'] ?? false),
            ];
        }

        return $out;
    }

    private static function sanitizeBannerImage(mixed $value): string
    {
        if (! is_string($value)) {
            return '';
        }
        $url = trim($value);
        if ($url === '') {
            return '';
        }
        $lower = strtolower($url);
        foreach (['javascript:', 'data:', 'vbscript:', 'file:'] as $bad) {
            if (str_starts_with($lower, $bad)) {
                return '';
            }
        }

        return $url;
    }
}
