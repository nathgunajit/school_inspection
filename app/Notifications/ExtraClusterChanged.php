<?php

namespace App\Notifications;

/** 16-12-2026 (round 59): a cluster was added to a CRCC's area as an extra charge, or taken away. */
class ExtraClusterChanged extends InAppAlert
{
    public function __construct(public string $cluster, public bool $added, public string $by) {}

    protected function kind(): string { return 'extra_cluster_changed'; }

    protected function icon(): string { return $this->added ? 'bi-geo-alt' : 'bi-geo'; }

    protected function title(): string { return $this->added ? 'Cluster '.$this->cluster.' was added to your area' : 'Cluster '.$this->cluster.' was removed from your area'; }

    protected function body(): string
    {
        return ($this->added ? 'You can now inspect its schools as an extra charge' : 'Its schools are no longer in your list').' (by '.$this->by.').';
    }

    protected function url(): string { return route('dashboard', [], false); }
}
