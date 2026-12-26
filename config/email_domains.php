<?php

/*
| Which e-mail domains can never confirm an affiliation (PRD 5.1). The rules
| apply to every source: ROR, representatives and staff. Subdomains of a listed
| domain are refused too. Free webmail and disposable providers are in the
| database (email_domain_blocklist).
*/

return [
    // Anyone can get an address or a site here.
    'shared_hosting' => [
        'altervista.org', 'appspot.com', 'azurewebsites.net', 'blogspot.com', 'bravenet.com', 'business.site', 'carrd.co', 'cloudfront.net',
        'firebaseapp.com', 'fly.dev', 'framer.website', 'free.fr', 'ghost.io', 'github.io', 'gitlab.io', 'glitch.me', 'godaddysites.com',
        'herokuapp.com', 'hubspotpagebuilder.com', 'jimdofree.com', 'jimdosite.com', 'livejournal.com', 'medium.com', 'mystrikingly.com', 'myshopify.com',
        'neocities.org', 'netlify.app', 'notion.site', 'onrender.com', 'pages.dev', 'readthedocs.io', 'sites.google.com', 'squarespace.com',
        'substack.com', 'surge.sh', 'tumblr.com', 'tripod.com', 'ucoz.com', 'vercel.app', 'web.app', 'webflow.io', 'webnode.page', 'webs.com',
        'weebly.com', 'wixsite.com', 'wixstudio.com', 'wordpress.com', 'workers.dev', 'yolasite.com', '000webhostapp.com',
    ],

    // Former students keep these addresses. "alumno" and "alumnos" are current students, so they are fine.
    'alumni_labels' => ['alumni', 'alum', 'alums', 'alumnae', 'alumnus', 'alumna', 'exalumnos', 'exalumno', 'ehemalige', 'egresados', 'egressos', 'exstudents'],
];
