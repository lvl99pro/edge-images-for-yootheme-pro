<?php

declare(strict_types=1);

namespace YooEdge;

use YOOtheme\Config;

/** Adds the setting to Settings → Advanced, right below YOOtheme's own "Image URLs". */
final class CustomizerField
{
    public const NAME = 'edge_images';
    private const FIELDS = 'customizer.panels.advanced.fields';

    public function __construct(private Config $config) {}

    public function handle(): void
    {
        $fields = $this->config->get(self::FIELDS);

        if (is_array($fields)) {
            $this->config->set(self::FIELDS, self::insert($fields));
        }
    }

    /**
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    public static function insert(array $fields): array
    {
        $out = [];

        foreach ($fields as $name => $field) {
            if ($name !== self::NAME) {
                $out[$name] = $field;
            }

            if ($name === 'image_urls') {
                $out[self::NAME] = self::field();
            }
        }

        return $out + [self::NAME => self::field()];
    }

    /** @return array<string, mixed> */
    public static function field(): array
    {
        return [
            'label' => 'Edge Images',
            'description' => 'Serve resized images through Cloudflare Image Transformations instead of'
                . ' generating them on this server. Enable Transformations for the zone in Cloudflare first.'
                . ' Test only changes requests that send the X-Edge-Images header.',
            'type' => 'select',
            'options' => [
                'Off' => Mode::OFF,
                'Test (X-Edge-Images header only)' => Mode::TEST,
                'On' => Mode::ON,
            ],
        ];
    }
}
