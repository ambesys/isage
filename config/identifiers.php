<?php

/*
| Types of linked identifiers (PRD 6.5). A type with `exclusive` belongs to one
| person or organization at a time. More types arrive with the profile links.
*/

return [
    'ror' => ['for' => 'organization', 'label' => 'ROR ID', 'exclusive' => true],
];
