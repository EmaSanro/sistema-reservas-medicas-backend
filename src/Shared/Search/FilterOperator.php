<?php
namespace App\Shared\Search;

enum FilterOperator: string {
    case LIKE_CONTAINS = 'LIKE_CONTAINS';
    case LIKE_STARTS_WITH = 'LIKE_STARTS_WITH';
    case EQUALS = 'EQUALS';
    /** Fecha: desde ese dia inclusive. */
    case DESDE = 'DESDE';
    /** Fecha: hasta ese dia inclusive (todas sus horas). */
    case HASTA = 'HASTA';
}
