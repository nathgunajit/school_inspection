<?php

namespace App\Enums;

enum UserLevel: string
{
    case StateAdmin = 'state_admin';
    case State = 'state';
    case District = 'district';
    case Block = 'block';
    case Cluster = 'cluster';
    // 09-12-2026: VSK (Vidya Samiksha Kendra) monitoring staff. Created by the State Admin (never registered), placed on a
    // district; they see that district's Cluster officers' (CRCC) inspections, call / video-call the CRCCs and add
    // follow-up notes. They do not inspect.
    case Vsk = 'vsk';

    public function label(): string
    {
        return match ($this) {
            self::StateAdmin => 'State Administrator',
            self::State => 'State Level',
            self::District => 'District Level',
            self::Block => 'Block Level',
            self::Cluster => 'Cluster Level',
            self::Vsk => 'VSK (Vidya Samiksha Kendra)',
        };
    }

    /** Bootstrap icon class (full `bi-` name, so tools/build-icons.cjs keeps it). */
    public function icon(): string
    {
        return match ($this) {
            self::StateAdmin => 'bi-shield-lock',
            self::State => 'bi-globe2',
            self::District => 'bi-buildings',
            self::Block => 'bi-grid-3x3-gap',
            self::Cluster => 'bi-pin-map',
            self::Vsk => 'bi-headset',
        };
    }

    /** 09-12-2026: colour of the user type (CSS .lvl-{tone}, app.scss $level-tones): one colour per type everywhere. */
    public function tone(): string
    {
        return match ($this) {
            self::StateAdmin => 'admin',
            self::State => 'state',
            self::District => 'district',
            self::Block => 'block',
            self::Cluster => 'cluster',
            self::Vsk => 'vsk',
        };
    }

    /** 09-12-2026: short name for badges ("Cluster", "VSK", "State Admin"). */
    public function shortLabel(): string
    {
        return match ($this) {
            self::StateAdmin => 'State Admin',
            self::Vsk => 'VSK',
            default => str_replace(' Level', '', $this->label()),
        };
    }

    /** Hierarchy rank: lower number = higher authority. */
    public function rank(): int
    {
        return match ($this) {
            self::StateAdmin => 0,
            self::State => 1,
            self::District => 2,
            self::Block => 3,
            self::Cluster => 4,
            self::Vsk => 2, // a district-wide viewer; InspectionVisibility gives it Cluster inspections only
        };
    }

    /** Levels an officer can self-register for (PRD 5.1). */
    public static function registrable(): array
    {
        return [self::State, self::District, self::Block, self::Cluster];
    }

    public function needsDistrict(): bool
    {
        return in_array($this, [self::District, self::Block, self::Cluster, self::Vsk], true);
    }

    public function needsBlock(): bool
    {
        return in_array($this, [self::Block, self::Cluster], true);
    }

    public function needsCluster(): bool
    {
        return $this === self::Cluster;
    }

    /** 09-12-2026: VSK monitoring staff (not an inspecting officer). */
    public function isVsk(): bool
    {
        return $this === self::Vsk;
    }

    /** The inspecting officer levels (no State Admin, no VSK), highest first. */
    public static function officerLevels(): array
    {
        return [self::State, self::District, self::Block, self::Cluster];
    }

    public function isStateWide(): bool
    {
        return in_array($this, [self::StateAdmin, self::State], true);
    }
}
