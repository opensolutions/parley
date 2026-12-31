<?php

declare(strict_types=1);

namespace Parley\Network;

/**
 * Some of a device's interfaces, by ifIndex. For example:
 *
 *     $switch->interfaces->physical()->up()->pluck('name');
 *
 * What the filters check is only requested from the device when they are used.
 *
 * @extends Collection<int, NetworkInterface>
 */
final readonly class InterfaceCollection extends Collection
{
    public function physical(): self
    {
        return $this->ofKind(InterfaceKind::Physical);
    }

    public function lags(): self
    {
        return $this->filter(fn (NetworkInterface $if) => $if->isLag());
    }

    public function subinterfaces(): self
    {
        return $this->ofKind(InterfaceKind::Subinterface);
    }

    public function vlans(): self
    {
        return $this->ofKind(InterfaceKind::Vlan);
    }

    /** Those of any of these kinds. See NetworkInterface::isKind(). */
    public function ofKind(InterfaceKind ...$kinds): self
    {
        return $this->filter(fn (NetworkInterface $if) => $if->isKind(...$kinds));
    }

    /** Those which are working */
    public function up(): self
    {
        return $this->filter(fn (NetworkInterface $if) => $if->isUp());
    }

    /** Those which are not shut down in the device's config, whether or not they are up */
    public function enabled(): self
    {
        return $this->filter(fn (NetworkInterface $if) => $if->isEnabled());
    }
}
