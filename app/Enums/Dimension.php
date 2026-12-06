<?php

namespace App\Enums;

use App\Models\Epidoxy;
use App\Models\Faith;
use App\Models\Languoid;
use App\Models\Node;
use App\Models\Script;
use LogicException;

/**
 * A way of classifying polities, and so a way of colouring the globe.
 *
 * Federations and regions come from the polities' own structure and the
 * geoscheme. Every other dimension is a taxonomy: a graph of nodes, of which
 * each polity is assigned one.
 *
 * The value doubles as the URL segment of /explore/globe/with/{dimension}.
 */
enum Dimension: string
{
    case Epidoxies = 'epidoxies';

    /** Membership in a federation or confederation; the globe's default view. */
    case Federations = 'federations';
    case Languages = 'languages';
    case Regions = 'regions';
    case Religions = 'religions';
    case Scripts = 'scripts';

    /**
     * @return NodeLevel[] the levels a polity may be assigned: a polity speaks a
     *                     language, not a family, and follows a sect, not a religion
     */
    public function assignableLevels(): array
    {
        return match ($this) {
            self::Languages => [NodeLevel::Language],
            self::Religions => [NodeLevel::Sect],
            default => $this->levels(),
        };
    }

    /** Whether this dimension is backed by nodes and assignments. */
    public function isTaxonomy(): bool
    {
        return $this !== self::Federations && $this !== self::Regions;
    }

    /** @return NodeLevel[] the levels this taxonomy's nodes may have */
    public function levels(): array
    {
        return match ($this) {
            self::Languages => [NodeLevel::Group, NodeLevel::Language],
            self::Scripts => [NodeLevel::Script],
            self::Religions => [NodeLevel::Religion, NodeLevel::Sect],
            self::Epidoxies => [NodeLevel::Epidoxy],
            default => $this->notATaxonomy(),
        };
    }

    /** @return class-string<Node> */
    public function nodeClass(): string
    {
        return match ($this) {
            self::Languages => Languoid::class,
            self::Scripts => Script::class,
            self::Religions => Faith::class,
            self::Epidoxies => Epidoxy::class,
            default => $this->notATaxonomy(),
        };
    }

    /** @return self[] */
    public static function taxonomies(): array
    {
        return array_values(array_filter(self::cases(), fn (self $dimension) => $dimension->isTaxonomy()));
    }

    /** The segment that selects this dimension in a URL; null for the default view. */
    public function urlSegment(): ?string
    {
        return $this === self::Federations ? null : $this->value;
    }

    /** @return string[] every segment a URL may select a dimension with */
    public static function urlSegments(): array
    {
        return array_values(array_filter(array_map(fn (self $dimension) => $dimension->urlSegment(), self::cases())));
    }

    private function notATaxonomy(): never
    {
        throw new LogicException("The {$this->value} dimension has no nodes.");
    }
}
