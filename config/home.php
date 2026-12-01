<?php

/*
 * Feature: Home presentation.
 * How it works: Stores editable homepage text, media slots, featured service IDs and service-tab content.
 */
return [
    'brand' => 'MiniMates',
    'hero' => [
        'image' => 'minimates-hero.jpg',
        'alt' => 'A contemporary home with warm timber, glowing windows and a quiet green garden at dusk',
        'eyebrow' => 'Home. Car. Everyday care.',
        'title' => 'MINIMATES',
        'description' => 'A little help with the places you live, the things you love, and the everyday in between.',
        'primary' => 'Explore the services',
        'secondary' => 'Make a request',
        'statement' => ['A LITTLE HELP.', 'A LOT MORE', 'LIVING.'],
    ],
    'overview' => [
        'eyebrow' => 'A considered everyday',
        'title' => ['CARE FOR YOUR HOME.', 'ROOM FOR YOUR LIFE.'],
        'description' => 'A freshly cleaned room. A repair finally taken care of. A car ready for the road. MiniMates brings everyday services into one thoughtful place, so you can find a clearer starting point.',
        'image' => 'minimates-interior.jpg',
        'alt' => 'A calm living room with natural textures, comfortable seating and soft daylight',
        'details' => [
            ['title' => 'Your home', 'copy' => 'Explore cleaning, plumbing, electrical work and AC care.'],
            ['title' => 'Your car', 'copy' => 'Discover car washing, repairs and painting.'],
            ['title' => 'Your request', 'copy' => 'Describe the work and set a budget that suits you.'],
            ['title' => 'Your workspace', 'copy' => 'Keep your service requests and recorded activity together.'],
        ],
    ],
    'services' => [
        'eyebrow' => 'The service collection',
        'title' => ['THOUGHTFUL HELP.', 'EVERYDAY POSSIBILITIES.'],
        'description' => 'A selection from our sample catalog. Explore the details and find your place to begin.',
        'features' => [
            ['id' => 'home-cleaning', 'image' => 'home-cleaning.jpg', 'label' => 'For your home', 'title' => 'A FRESH PERSPECTIVE.', 'description' => 'Make room for a slower morning, a comfortable evening, and a home that feels a little more like you.'],
            ['id' => 'plumbing', 'image' => 'plumbing-repair.jpg', 'label' => 'For the little fixes', 'title' => 'BACK TO EVERYDAY.', 'description' => 'From the dripping tap to the job you have been putting off. Explore practical help with home repairs.'],
            ['id' => 'car-wash', 'image' => 'minimates-car.jpg', 'label' => 'For the road ahead', 'title' => 'CARE BEYOND HOME.', 'description' => 'A fresh finish. A comfortable ride. Discover car washing, repairs and painting in the service catalog.'],
        ],
    ],
    'lifestyle' => [
        'eyebrow' => 'Explore your everyday',
        'title' => ['SMALL THINGS.', 'WELL CARED FOR.'],
        'tabs' => [
            ['label' => 'Home care', 'category' => 'cleaning', 'image' => 'kitchen-cleaning.jpg', 'alt' => 'A kitchen being carefully cleaned', 'title' => 'A clearer space.', 'copy' => 'Discover cleaning services for kitchens, bathrooms and the rooms where life happens.'],
            ['label' => 'Repairs', 'category' => 'electrical', 'image' => 'electrical-service.jpg', 'alt' => 'A technician working on an electrical installation', 'title' => 'The details matter.', 'copy' => 'Explore electrical work, plumbing and AC servicing for everyday home maintenance.'],
            ['label' => 'Moving', 'category' => 'moving', 'image' => 'moving-home.jpg', 'alt' => 'Boxes and belongings ready for a move', 'title' => 'Room for a new beginning.', 'copy' => 'Find a starting point for packing, moving and settling into your next home.'],
            ['label' => 'Car care', 'category' => 'car-wash', 'image' => 'minimates-car.jpg', 'alt' => 'A sports car parked outdoors among trees', 'title' => 'Ready for what is next.', 'copy' => 'Browse car washing, repair and painting services in the sample catalog.'],
        ],
    ],
    'approach' => [
        'eyebrow' => 'The MiniMates approach',
        'title' => ['CLEAR DETAILS.', 'CONSIDERED CHOICES.'],
        'image' => 'minimates-interior.jpg',
        'items' => [
            ['title' => 'Explore with clarity', 'copy' => 'Read service descriptions and sample starting prices before choosing a direction.'],
            ['title' => 'Make it your own', 'copy' => 'Create a service request with your location, preferred date and budget range.'],
            ['title' => 'Keep things together', 'copy' => 'Manage your saved requests, update your profile and review your recorded bookings.'],
        ],
    ],
    'request' => [
        'eyebrow' => 'Start where you are',
        'title' => ['YOUR PLACE.', 'YOUR PLANS.'],
        'description' => 'Every task begins somewhere. Add your location and the details that matter when you create a service request.',
        'image' => 'minimates-hero.jpg',
        'steps' => [
            ['title' => 'Tell us where', 'copy' => 'Add the location where the work is needed.'],
            ['title' => 'Describe the work', 'copy' => 'Choose a category and explain your task.'],
            ['title' => 'Set your preferences', 'copy' => 'Save your budget, preferred date and bidding deadline.'],
        ],
    ],
    'ending' => [
        'eyebrow' => 'A little help starts here',
        'title' => ['MAKE ROOM', 'FOR A LITTLE', 'MORE LIVING.'],
        'copy' => 'Create an account to save service requests, keep your details up to date and make a start on your everyday plans.',
        'note' => 'Submit pending requests from sample listings. Provider confirmation, provider offers and payments are not available.',
        'primary' => 'Create your account',
        'secondary' => 'Your workspace',
    ],
];
