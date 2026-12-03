<?php
/*
 * The only file a website needs to include:
 *     require __DIR__ . '/backend/init.php';
 * It gives you the database, the form helpers (form_action(), form_guard_fields()) and content queries.
 */
require_once __DIR__ . '/core/bootstrap.php';
require_once __DIR__ . '/core/forms.php';
require_once __DIR__ . '/core/content.php';
