<?php
// Business details shown on the site. Secrets live in .env, never here.
require_once dirname(__DIR__) . '/backend/init.php';
require_once __DIR__ . '/view.php';

const SITE_NAME = 'Swasti Home Decor';
const SITE_PHONE = '+91 70530 94789';
const SITE_TEL = '+917053094789';
const SITE_WA = '917053094789';
const SITE_LOCATION = 'Greater Noida, Gautam Budh Nagar, Uttar Pradesh';
const SITE_SERVICE_NOTE = 'Doorstep Service Available in Greater Noida';

// Set to true after replacing the sample reviews on the home page with real customer reviews.
const SHOW_REVIEWS = false;
