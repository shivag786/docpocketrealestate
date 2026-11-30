<?php

return [

    /*
    |--------------------------------------------------------------------------
    | States and Union Territories
    |--------------------------------------------------------------------------
    |
    | The 28 states and 8 union territories, as constituted after the 2019
    | reorganisation of Jammu & Kashmir and the 2020 merger of Daman & Diu with
    | Dadra & Nagar Haveli.
    |
    | Config rather than an enum, and a plain list rather than code/name pairs:
    | the value stored on a member IS the name that gets printed on the welcome
    | letter and read back by staff. A code would force every screen to
    | translate, and would break the day the client wants to add a region we do
    | not know about.
    |
    | Grouped so the form can render an <optgroup> — an operator looking for
    | "Delhi" should not have to scan past 28 states first.
    |
    */

    'states' => [
        'States' => [
            'Andhra Pradesh',
            'Arunachal Pradesh',
            'Assam',
            'Bihar',
            'Chhattisgarh',
            'Goa',
            'Gujarat',
            'Haryana',
            'Himachal Pradesh',
            'Jharkhand',
            'Karnataka',
            'Kerala',
            'Madhya Pradesh',
            'Maharashtra',
            'Manipur',
            'Meghalaya',
            'Mizoram',
            'Nagaland',
            'Odisha',
            'Punjab',
            'Rajasthan',
            'Sikkim',
            'Tamil Nadu',
            'Telangana',
            'Tripura',
            'Uttar Pradesh',
            'Uttarakhand',
            'West Bengal',
        ],

        'Union Territories' => [
            'Andaman and Nicobar Islands',
            'Chandigarh',
            'Dadra and Nagar Haveli and Daman and Diu',
            'Delhi',
            'Jammu and Kashmir',
            'Ladakh',
            'Lakshadweep',
            'Puducherry',
        ],
    ],

];
