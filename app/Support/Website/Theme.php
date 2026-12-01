<?php

declare(strict_types=1);

namespace App\Support\Website;

/**
 * One website theme, read from resources/themes/{key}/theme.json. A theme brings its own layout,
 * section variants and assets; content is shared by every theme.
 */
final readonly class Theme
{
    /**
     * @param  list<string>  $sections  Sections this theme can show.
     * @param  array<string, string>  $defaults  primary, accent, background, ink, heading_font, body_font, radius
     * @param  array<string, string>  $surfaces  paper, card, sunken, line, line-strong, ink, ink-soft
     * @param  array<string, string>  $variants  Section key => variant name, for the theme's own Blade.
     */
    public function __construct(
        public string $key,
        public string $name,
        public string $description,
        public string $path,
        public array $sections,
        public array $defaults,
        public array $surfaces,
        public array $variants,
        public string $preview,
    ) {}

    /** @param array<string, mixed> $json */
    public static function fromJson(string $key, string $path, array $json): self
    {
        return new self(
            $key,
            (string) ($json['name'] ?? ucfirst($key)),
            (string) ($json['description'] ?? ''),
            $path,
            array_values(array_intersect(array_map(strval(...), (array) ($json['sections'] ?? [])), Website::SECTIONS)),
            array_map(strval(...), (array) ($json['defaults'] ?? [])),
            array_map(strval(...), (array) ($json['surfaces'] ?? [])),
            array_map(strval(...), (array) ($json['variants'] ?? [])),
            (string) ($json['preview'] ?? 'preview.svg'),
        );
    }

    public function supports(string $section): bool
    {
        return in_array($section, $this->sections, true);
    }

    /** View name: the theme's own file when it has one, else the shared section. */
    public function view(string $name): string
    {
        return view()->exists("theme-{$this->key}::{$name}") ? "theme-{$this->key}::{$name}" : "website.{$name}";
    }

    /** @return list<string> Vite entries of this theme. */
    public function assets(): array
    {
        return array_values(array_filter(
            ["resources/themes/{$this->key}/assets/theme.css", "resources/themes/{$this->key}/assets/theme.js"],
            fn (string $file): bool => is_file(base_path($file)),
        ));
    }

    public function previewUrl(): string
    {
        return route('website.theme-preview', ['theme' => $this->key]);
    }

    public function previewFile(): ?string
    {
        foreach (['preview.png', $this->preview, 'preview.svg'] as $file) {
            if (is_file($this->path.DIRECTORY_SEPARATOR.$file)) {
                return $this->path.DIRECTORY_SEPARATOR.$file;
            }
        }

        return null;
    }
}
