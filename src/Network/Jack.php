<?php

declare(strict_types=1);

namespace OpenSolutions\Parley\Network;

/**
 * A type of connector
 */
enum Jack: string
{
    case Rj45 = 'rj45';
    case Rj45S = 'rj45S';
    case FiberLc = 'fiberLC';
    case FiberSc = 'fiberSC';
    case FiberSt = 'fiberST';
    case FiberMic = 'fiberMIC';
    case Mtrj = 'mtrj';
    case SfpPlusDa = 'sfpPlusDA';
    case Cx4 = 'cx4';
    case Hssdc = 'hssdc';
    case Db9 = 'db9';
    case Bnc = 'bnc';
    case Faui = 'fAUI';
    case Maui = 'mAUI';
    case Telco = 'telco';
    case Other = 'other';
}
