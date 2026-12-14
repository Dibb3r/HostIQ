<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_connect.php';
// Retrocompatibilità: la UI unificata è admin/auth_mail.php
accRedirect('admin/auth_mail.php?tab=microsoft');
