<?php

declare(strict_types=1);

namespace Parley\Network;

/**
 * How far two routers have got in sharing their routes
 */
enum OspfState: string
{
    case Down = 'down';
    case Attempt = 'attempt';
    case Init = 'init';
    /** This is normal for two routers on a shared network if neither is the designated router or its backup */
    case TwoWay = '2-way';
    case ExchangeStart = 'exchange-start';
    case Exchange = 'exchange';
    case Loading = 'loading';
    case Full = 'full';
}
