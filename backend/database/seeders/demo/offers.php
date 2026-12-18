<?php

/*
 * Demo trades, donations and ratings for DemoSeeder (#14), so the front end can try every status of an offer.
 * They are made with OfferService, as the API would: the same checks, book locks, cards and notifications.
 *
 * - "requester": slug of a demo user; "book": [owner slug, title] of a demo book, or ['real', title] for a book of
 *   a real user (skipped if there is none, e.g. in a local database).
 * - "offered": title of a book of the requester (a trade), or null (a donation).
 * - "days_ago": when the request was made (open ones are recent: they expire 3 days later, RN-10); "then" is what
 *   happened next, one day later each step:
 *   accept, reject, cancel (the requester withdraws it), expire (3 days without an answer),
 *   complete (accepted and both confirmed the delivery), or ['counteroffer', title of another book of the requester].
 * - "requester_confirmed": only the requester has confirmed the delivery so far (#63).
 * - "ratings": by 'requester' or 'owner' (the other party is the one rated). Only published when both rated (RN-13).
 * Order matters: an offer is accepted after the ones above it exist (that is how RN-06 rejects Gorka's).
 */

return [
    // ---------------------------------------------------------------- open: pending and counteroffer
    // Two requests for the same book of a real user: accepting one rejects the other (RN-06)
    ['requester' => 'itziar', 'book' => ['real', 'Una corte de rosas y espinas'], 'offered' => 'El nombre del viento', 'message' => '¡Hola! Llevo tiempo queriendo leer esta saga. Te cambio El nombre del viento, está como nuevo.', 'days_ago' => 0],
    ['requester' => 'mikel', 'book' => ['real', 'Una corte de rosas y espinas'], 'offered' => 'The Hobbit', 'message' => null, 'days_ago' => 0],

    ['requester' => 'ane', 'book' => ['asier', 'Dune'], 'offered' => 'Los pilares de la Tierra', 'message' => 'Me apetece algo de ciencia ficción. ¿Te interesa?', 'days_ago' => 0],
    // Two people ask for the same donation: Nerea chooses who gets it (#61)
    ['requester' => 'irati', 'book' => ['nerea', 'El principito'], 'offered' => null, 'message' => 'Es para practicar francés con mi hermana pequeña. ¡Gracias!', 'days_ago' => 0],
    ['requester' => 'maite', 'book' => ['nerea', 'El principito'], 'offered' => null, 'message' => null, 'days_ago' => 0],
    ['requester' => 'unai', 'book' => ['carlos', 'Cosmos'], 'offered' => 'Persépolis', 'message' => null, 'days_ago' => 1, 'then' => ['counteroffer', 'Blacksad']],

    // ---------------------------------------------------------------- accepted (Gorka's is rejected by RN-06)
    ['requester' => 'gorka', 'book' => ['ane', 'La sombra del viento'], 'offered' => 'El resplandor', 'message' => null, 'days_ago' => 3],
    ['requester' => 'amaia', 'book' => ['ane', 'La sombra del viento'], 'offered' => 'Una habitación propia', 'message' => 'Podemos quedar en el Casco Viejo cuando quieras.', 'days_ago' => 3, 'then' => 'accept'],
    ['requester' => 'leire', 'book' => ['maria', '1080 recetas de cocina'], 'offered' => null, 'message' => 'Me acabo de independizar y no sé ni freír un huevo 😅', 'days_ago' => 4, 'then' => 'accept', 'requester_confirmed' => true],

    // ---------------------------------------------------------------- closed: rejected, cancelled, expired
    ['requester' => 'jon', 'book' => ['itziar', 'Juego de tronos'], 'offered' => 'Patria', 'message' => null, 'days_ago' => 5, 'then' => 'reject'],
    ['requester' => 'xabier', 'book' => ['carlos', 'Homo Deus'], 'offered' => 'Hábitos atómicos', 'message' => null, 'days_ago' => 6, 'then' => 'cancel'],
    ['requester' => 'pablo', 'book' => ['laura', 'Los hombres que no amaban a las mujeres'], 'offered' => 'Cien años de soledad', 'message' => '¿Lo cambiarías por un clásico?', 'days_ago' => 5, 'then' => 'expire'],

    // ---------------------------------------------------------------- completed, with ratings
    ['requester' => 'maite', 'book' => ['asier', 'Pride and Prejudice'], 'offered' => 'Jane Eyre', 'message' => null, 'days_ago' => 20, 'then' => 'complete', 'ratings' => [
        ['by' => 'requester', 'score' => 5, 'comment' => 'Muy puntual y el libro, impecable.'],
        ['by' => 'owner', 'score' => 4, 'comment' => null],
    ]],
    ['requester' => 'unai', 'book' => ['iker', 'V for Vendetta'], 'offered' => 'The Dark Knight Returns', 'message' => null, 'days_ago' => 15, 'then' => 'complete', 'ratings' => [
        ['by' => 'requester', 'score' => 5, 'comment' => 'Todo perfecto, repetiría.'],
        ['by' => 'owner', 'score' => 5, 'comment' => 'Un placer, gracias.'],
    ]],
    ['requester' => 'amaia', 'book' => ['nerea', 'Las brujas'], 'offered' => null, 'message' => 'Es para mi sobrino, ¡le va a encantar!', 'days_ago' => 12, 'then' => 'complete', 'ratings' => [
        ['by' => 'requester', 'score' => 5, 'comment' => 'Muy amable, gracias por el regalo.'],
        ['by' => 'owner', 'score' => 3, 'comment' => 'Llegó media hora tarde, pero bien.'],
    ]],
    ['requester' => 'gorka', 'book' => ['laura', 'La chica del tren'], 'offered' => 'Cementerio de animales', 'message' => null, 'days_ago' => 10, 'then' => 'complete', 'ratings' => [
        ['by' => 'requester', 'score' => 4, 'comment' => null],
        ['by' => 'owner', 'score' => 2, 'comment' => 'El libro tenía más subrayados de lo que decía.'],
    ]],
    // Only Carlos has rated: his rating stays hidden until Mikel rates back (RN-13)
    ['requester' => 'carlos', 'book' => ['mikel', 'The Left Hand of Darkness'], 'offered' => 'Breve historia del tiempo', 'message' => null, 'days_ago' => 8, 'then' => 'complete', 'ratings' => [
        ['by' => 'requester', 'score' => 4, 'comment' => 'Buen trato.'],
    ]],
];
