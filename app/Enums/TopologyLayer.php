<?php

namespace App\Enums;

/**
 * The layers of the source map, under the names they have in its files. A
 * layer missing here is reported by the import, so that new content in a file
 * does not go unnoticed.
 */
enum TopologyLayer: string
{
    case ClimateZones = 'Climate Zones';
    case ExclusiveEconomicZones = 'Exclusive Economic Zones';
    case FederalStates = 'Federal States';
    case FederatedStates = 'Federated States';
    case Landmasses = 'Landmasses';
    case PhytogeographicalZones = 'Phytogeographical Zones';
    case UnitaryStates = 'Unitary States';
    case ZoogeographicalZones = 'Zoogeographical Zones';
}
