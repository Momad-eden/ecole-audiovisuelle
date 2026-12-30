<?php

namespace App\Policies;

/** Médiathèque : les mêmes personnes que pour les pages et les actualités. */
class MediaAssetPolicy extends RolePolicy
{
    protected array $view = ['directeur', 'communication'];

    protected ?array $create = ['directeur', 'communication'];

    protected array $edit = ['directeur', 'communication'];

    protected array $delete = ['directeur', 'communication'];
}
