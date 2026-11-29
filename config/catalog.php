<?php

/*
 * Feature: Service catalog.
 * How it works: Defines request categories and sample service descriptions, images, providers and BDT starting prices.
 */
return [
    'categories' => ['cleaning' => 'Cleaning', 'plumbing' => 'Plumbing', 'electrical' => 'Electrical', 'ac-repair' => 'AC care', 'moving' => 'Moving', 'beauty' => 'Personal care', 'car-wash' => 'Car wash', 'car-repair' => 'Car repair', 'car-painting' => 'Car painting'],
    'services' => [
        ['id' => 'home-cleaning', 'name' => 'Deep Home Cleaning', 'category' => 'cleaning', 'category_label' => 'Home cleaning', 'image' => 'home-cleaning.jpg', 'description' => 'A thoughtful refresh for your living spaces, from the everyday surfaces to the overlooked corners.', 'price' => 1500, 'provider' => 'Nusrat’s Cleaning Team'],
        ['id' => 'ac-servicing', 'name' => 'AC Repair & Servicing', 'category' => 'ac-repair', 'category_label' => 'AC care', 'image' => 'ac-servicing.jpg', 'description' => 'Explore cleaning and maintenance for a cooler, more comfortable home.', 'price' => 800, 'provider' => 'Shuvo AC Care'],
        ['id' => 'plumbing', 'name' => 'Professional Plumbing', 'category' => 'plumbing', 'category_label' => 'Plumbing', 'image' => 'plumbing-repair.jpg', 'description' => 'A helping hand for the drips, leaks, and plumbing problems on your to-do list.', 'price' => 500, 'provider' => 'Rahim Home Solutions'],
        ['id' => 'electrical', 'name' => 'Electrical Installation', 'category' => 'electrical', 'category_label' => 'Electrical', 'image' => 'electrical-service.jpg', 'description' => 'Explore installation and repair services for your everyday electrical needs.', 'price' => 700, 'provider' => 'Mizan Electric Care'],
        ['id' => 'moving', 'name' => 'Home Shifting Assistance', 'category' => 'moving', 'category_label' => 'Moving', 'image' => 'moving-home.jpg', 'description' => 'Discover a little extra help for packing up and settling into your next home.', 'price' => 2500, 'provider' => 'HomeTrail Movers'],
        ['id' => 'bathroom-cleaning', 'name' => 'Bathroom Cleaning', 'category' => 'cleaning', 'category_label' => 'Home cleaning', 'image' => 'bathroom-cleaning.jpg', 'description' => 'Give one of the busiest rooms in your home a focused, fresh start.', 'price' => 900, 'provider' => 'Fresh Corners'],
        ['id' => 'car-wash', 'name' => 'Car Wash & Detailing', 'category' => 'car-wash', 'category_label' => 'Car wash', 'image' => 'car-wash.svg', 'description' => 'Explore exterior washing, interior cleaning and detailing for a fresh, comfortable ride.', 'price' => 600, 'provider' => 'Sample Car Wash Team'],
        ['id' => 'car-repair', 'name' => 'Car Repair & Maintenance', 'category' => 'car-repair', 'category_label' => 'Car repair', 'image' => 'car-repair.svg', 'description' => 'Find help with vehicle diagnostics, routine maintenance and repairs to keep your car running smoothly.', 'price' => 1500, 'provider' => 'Sample Auto Repair Team'],
        ['id' => 'car-painting', 'name' => 'Car Painting & Touch-ups', 'category' => 'car-painting', 'category_label' => 'Car painting', 'image' => 'car-painting.svg', 'description' => 'Explore scratch touch-ups, panel painting and full exterior repainting to refresh your car’s finish.', 'price' => 5000, 'provider' => 'Sample Auto Paint Team'],
    ],
];
