<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Network;

/**
 * Whether a port or transceiver has a link and, if not, perhaps why. These are those in IEEE 802.3.
 */
enum MediaAvailability: string
{
    case Available = 'available';
    case AvailableReduced = 'availableReduced';
    case NotAvailable = 'notAvailable';
    case Ready = 'ready';
    case Offline = 'offline';
    case RemoteFault = 'remoteFault';
    case InvalidSignal = 'invalidSignal';
    case RemoteJabber = 'remoteJabber';
    case RemoteLinkLoss = 'remoteLinkLoss';
    case RemoteTest = 'remoteTest';
    case AutoNegError = 'autoNegError';
    case PmdLinkFault = 'pmdLinkFault';
    case WisFrameLoss = 'wisFrameLoss';
    case WisSignalLoss = 'wisSignalLoss';
    case PcsLinkFault = 'pcsLinkFault';
    case ExcessiveBer = 'excessiveBER';
    case DxsLinkFault = 'dxsLinkFault';
    case PxsLinkFault = 'pxsLinkFault';
    case Unknown = 'unknown';
    case Other = 'other';
}
