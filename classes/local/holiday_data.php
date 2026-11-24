<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace local_flowsupervisor\local;

/**
 * Official labour holidays of Spain, national and of each autonomous community and the cities of
 * Ceuta and Melilla, as published every year in the BOE by the Dirección General de Trabajo
 * (Real Decreto 2001/1983, article 45.4). Generated from the XML of the BOE; do not edit by hand.
 * Local holidays of each town (two a year) are not here: the centre adds them in the settings.
 *
 * Each date (YYYYMMDD) has the regions where it is a holiday ('*' for all of them, otherwise ISO
 * 3166-2:ES codes separated by spaces) and its name.
 *
 * @package    local_flowsupervisor
 * @copyright  2026 FormaFlow (Rocío Fernández Peral)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class holiday_data {
    /**
     * Holidays by year.
     *
     * @var array<int, array<int, array{0:string,1:string}>>
     */
    public const YEARS = [
        // BOE-A-2025-21667, Resolución de 17 de octubre de 2025 (BOE 28/10/2025).
        2026 => [
            20260101 => ['*', 'Año Nuevo'],
            20260106 => ['*', 'Epifanía del Señor'],
            20260228 => ['AN', 'Día de Andalucía'],
            20260302 => ['IB', 'Lunes siguiente al Día de les Illes Balears'],
            20260319 => ['GA MC NC PV VC', 'San José'],
            20260320 => ['ML', 'Fiesta del Eid Fitr'],
            20260402 => ['AN AR AS IB CN CB CM CL EX GA MD MC NC PV RI CE ML', 'Jueves Santo'],
            20260403 => ['*', 'Viernes Santo'],
            20260406 => ['IB CM CT NC PV RI VC', 'Lunes de Pascua'],
            20260423 => ['AR CL', 'San Jorge/Día de Aragón / Fiesta de Castilla y León'],
            20260501 => ['*', 'Fiesta del Trabajo'],
            20260502 => ['MD', 'Fiesta de la Comunidad de Madrid'],
            20260527 => ['CE ML', 'Fiesta Sacrificio-Eidul Adha / Fiesta Sacrificio-Aid al Adha'],
            20260530 => ['CN', 'Día de Canarias'],
            20260604 => ['CM', 'Corpus Christi'],
            20260609 => ['MC RI', 'Día de la Región de Murcia / Día de la Rioja'],
            20260624 => ['CT GA VC', 'San Juan'],
            20260725 => ['GA PV', 'Santiago Apóstol/Día Nacional de Galicia'],
            20260728 => ['CB', 'Día de las Instituciones de Cantabria'],
            20260805 => ['CE', 'Nuestra Señora de África'],
            20260815 => ['*', 'Asunción de la Virgen'],
            20260902 => ['CE', 'Día de Ceuta'],
            20260908 => ['AS EX', 'Día de Asturias / Día de Extremadura'],
            20260911 => ['CT', 'Fiesta Nacional de Cataluña'],
            20260915 => ['CB', 'La Bien Aparecida'],
            20261009 => ['VC', 'Día de la Comunitat Valenciana'],
            20261012 => ['*', 'Fiesta Nacional de España'],
            20261102 => ['AN AR AS CN CM CL EX MD NC', 'Día siguiente a Todos los Santos'],
            20261207 => ['AN AR AS CB CL EX MD MC RI ML', 'Lunes siguiente al Día de la Constitución Española'],
            20261208 => ['*', 'Inmaculada Concepción'],
            20261225 => ['*', 'Natividad del Señor'],
            20261226 => ['IB CT', 'San Esteban'],
        ],
        // BOE-A-2026-21254, Resolución de 8 de octubre de 2026 (BOE 13/10/2026).
        2027 => [
            20270101 => ['*', 'Año Nuevo'],
            20270106 => ['*', 'Epifanía del Señor'],
            20270301 => ['AN IB', 'Día de Andalucía / Día de les Illes Balears'],
            20270310 => ['ML', 'Fiesta del Eid Fitr'],
            20270319 => ['GA MD MC NC VC', 'San José'],
            20270325 => ['AN AR AS IB CN CB CM CL EX GA MD MC NC PV RI CE ML', 'Jueves Santo'],
            20270326 => ['*', 'Viernes Santo'],
            20270329 => ['IB CT NC PV RI VC', 'Lunes de Pascua'],
            20270423 => ['AR CL', 'San Jorge/Día de Aragón / Fiesta de Castilla y León'],
            20270501 => ['*', 'Fiesta del Trabajo'],
            20270517 => ['GA CE ML', 'Día de las Letras Gallegas / Eidul Adha-Fiesta Sacrificio / Fiesta Sacrificio-Aid Al Adha'],
            20270527 => ['CM', 'Corpus Christi'],
            20270531 => ['CM', 'Día de Castilla-La Mancha'],
            20270609 => ['MC RI', 'Día de la Región de Murcia / Día de La Rioja'],
            20270624 => ['CT', 'Día de San Juan'],
            20270728 => ['CB', 'Día de las Instituciones de Cantabria'],
            20270805 => ['CE', 'Nuestra Señora de África'],
            20270816 => ['AN AR AS CN CL MD', 'Lunes siguiente a asunción de la Virgen'],
            20270908 => ['AS EX', 'Día de Asturias / Día de Extremadura'],
            20270911 => ['CT', 'Fiesta Nacional de Cataluña'],
            20270915 => ['CB', 'La Bien Aparecida'],
            20271007 => ['PV', 'Aniversario 1er Gobierno Euskadi'],
            20271009 => ['VC', 'Día de la Comunitat Valenciana'],
            20271011 => ['EX', 'Sustitución 15 de agosto'],
            20271012 => ['*', 'Fiesta Nacional de España'],
            20271101 => ['*', 'Todos los Santos'],
            20271206 => ['*', 'Día de la Constitución Española'],
            20271208 => ['*', 'Inmaculada Concepción'],
            20271225 => ['*', 'Natividad del Señor'],
        ],
    ];
}
