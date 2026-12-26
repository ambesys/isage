<?php

namespace Modules\Search\Support;

/** What a member can be open to in the expert finder. The keys are columns of user_preferences and values in the search copy. */
final class ExpertChoices
{
    public const LABELS = ['open_to_review' => 'Peer review', 'open_to_expert_requests' => 'Expert requests'];
}
