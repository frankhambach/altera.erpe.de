<?php

namespace App\Enums;

/**
 * The power arrangement a polity stands in.
 *
 * Federations and confederations are unions of members. Members and
 * dependencies hang off a parent; every other kind stands at the top level.
 */
enum PolityKind: string
{
    /** Capital territory: the member holding a union's capital. */
    case Archidistrict = 'archidistrict';

    /** Federated autonomy: a non-sovereign member of a federation. */
    case Codependency = 'codependency';

    /** Confederate sovereignty: a union of sovereign interdependencies. */
    case Confederation = 'confederation';

    /** Dependent territory: belongs to another polity but lies apart from it. */
    case Dependency = 'dependency';

    /** Federal sovereignty: a union of non-sovereign codependencies. */
    case Federation = 'federation';

    /** Unitary sovereignty: a fully sovereign state governed as one piece. */
    case Independency = 'independency';

    /** Confederated sovereignty: a sovereign member of a confederation. */
    case Interdependency = 'interdependency';

    /** Reserve territory, administered by the Society of Nations. */
    case Mandate = 'mandate';

    /** @return PolityKind[] the kinds a parent of this kind may have */
    public function allowedParentKinds(): array
    {
        return match ($this) {
            self::Codependency => [self::Federation],
            self::Interdependency => [self::Confederation],
            self::Archidistrict => [self::Federation, self::Confederation],
            self::Dependency => [self::Independency, self::Federation, self::Confederation],
            default => [],
        };
    }

    /** Whether this kind must have a parent. Every other kind must not. */
    public function hasParent(): bool
    {
        return $this->allowedParentKinds() !== [];
    }

    /**
     * Whether a polity of this kind takes its area and region from its parent
     * instead of holding its own. True for members only: a dependency places
     * itself, and may lie in a different area and region from its parent.
     */
    public function inheritsPlacement(): bool
    {
        return $this->isMember();
    }

    /**
     * Whether a polity of this kind is a cell of the land partition: its land is
     * not the union of other polities' land. Only atomic polities store
     * geometry, and only they are drawn on the globe.
     *
     * A dependency does not make its parent non-atomic, because it holds land
     * outside the parent's.
     */
    public function isAtomic(): bool
    {
        return ! $this->isFederal();
    }

    /** Whether this kind is a union of members. */
    public function isFederal(): bool
    {
        return $this === self::Federation || $this === self::Confederation;
    }

    /** Whether this kind is a member of a union. */
    public function isMember(): bool
    {
        return in_array($this, [self::Codependency, self::Interdependency, self::Archidistrict], true);
    }

    public function selfRule(): SelfRule
    {
        return match ($this) {
            self::Independency, self::Federation, self::Confederation, self::Interdependency => SelfRule::Sovereignty,
            self::Codependency => SelfRule::Autonomy,
            self::Mandate, self::Archidistrict, self::Dependency => SelfRule::Territory,
        };
    }
}
