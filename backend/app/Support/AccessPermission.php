<?php

namespace App\Support;

final class AccessPermission
{
    public const DASHBOARD_VIEW = 'dashboard.view';
    public const SPACES_VIEW = 'spaces.view';
    public const SPACES_MANAGE = 'spaces.manage';
    public const BOOKINGS_VIEW = 'bookings.view';
    public const BOOKINGS_PEOPLE_VIEW = 'bookings.people.view';
    public const BOOKINGS_CREATE = 'bookings.create';
    public const BOOKINGS_REVIEW = 'bookings.review';
    public const BOOKINGS_CANCEL = 'bookings.cancel';
    public const REPORTS_VIEW = 'reports.view';

    /** @return array<string,string> */
    public static function options(): array
    {
        return [
            self::DASHBOARD_VIEW => 'Dashboard administrativo',
            self::SPACES_VIEW => 'Consultar salas',
            self::SPACES_MANAGE => 'Cadastrar e configurar salas',
            self::BOOKINGS_VIEW => 'Consultar reservas',
            self::BOOKINGS_PEOPLE_VIEW => 'Consultar nomes e contatos de solicitantes',
            self::BOOKINGS_CREATE => 'Solicitar locações',
            self::BOOKINGS_REVIEW => 'Aprovar ou recusar solicitações',
            self::BOOKINGS_CANCEL => 'Cancelar locações',
            self::REPORTS_VIEW => 'Consultar relatórios administrativos',
        ];
    }
}
