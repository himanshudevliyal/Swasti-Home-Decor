<?php
/*
 * PROJECT SETTINGS. When you reuse this backend folder in another website, this is the file to edit.
 * Passwords and server details do not belong here: they go in .env.
 */
return [
    'name' => 'Swasti Home Decor',

    // Turn off what a project does not need. Options: 'posts', 'pages', 'products'
    'modules' => ['posts', 'pages'],

    // Public address prefixes (the site's .htaccess must route them)
    'routes' => ['post' => 'blog', 'product' => 'products'],

    // Reusable dropdown lists
    'choices' => [
        'services' => ['Curtain Stitching', 'Rod & Channel Fitting', 'Stitching With My Fabric', 'Alteration', 'Sofa Covers', 'Wallpaper', 'Home Furnishing', 'Other'],
    ],

    /*
     * Forms. The HTML form sends <input type="hidden" name="form" value="KEY">.
     * Field types: name, phone, email, text, choice (needs 'choices'), future_date
     * Fields called name, phone, email, area, service, date and message get their own database column;
     * any other field name is stored in the "extra" column, so new fields need no database change.
     * 'newsletter' is built in and needs no entry here.
     */
    'forms' => [
        'visit' => [
            'subject' => 'New home visit request',
            'success' => 'Thank you! Our team will call you shortly to confirm your home visit.',
            'sources' => ['hero', 'contact'],
            'fields' => [
                'name' => ['type' => 'name', 'required' => true, 'label' => 'Name'],
                'phone' => ['type' => 'phone', 'required' => true, 'label' => 'Phone'],
                'area' => ['type' => 'text', 'max' => 120, 'required' => true, 'label' => 'Area'],
                'service' => ['type' => 'choice', 'choices' => 'services', 'required' => true, 'label' => 'Service'],
                'date' => ['type' => 'future_date', 'label' => 'Preferred date'],
                'message' => ['type' => 'text', 'max' => 1000, 'label' => 'Message'],
            ],
        ],
        // A general contact form, ready for any project
        'contact' => [
            'subject' => 'New contact message',
            'success' => 'Thank you! We will get back to you shortly.',
            'fields' => [
                'name' => ['type' => 'name', 'required' => true, 'label' => 'Name'],
                'phone' => ['type' => 'phone', 'required' => true, 'label' => 'Phone'],
                'email' => ['type' => 'email', 'label' => 'Email'],
                'subject' => ['type' => 'text', 'max' => 150, 'label' => 'Subject'],
                'message' => ['type' => 'text', 'max' => 1000, 'required' => true, 'label' => 'Message'],
            ],
        ],
    ],
];
