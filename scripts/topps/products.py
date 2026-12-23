"""Which PDF is which, and what Topps calls each insert in its two documents.

A section is keyed by its heading in the checklist. `odds` is what the odds sheet
calls it, `count` the number of different cards, `name` what we store as the
insert. `runs` are print runs Topps does not print on the odds sheet; the ones
here come from Checklist Insider's set guides and are checked against the odds.
A `ladder` run applies to every insert in the set and is kept only where the odds
agree or cannot say.
"""

MLB = 'Mickey & Friends MLB Home Jersey Set'


def section(key, name, odds, count, **more):
    return {'key': key, 'name': name, 'odds': odds, 'count': count, **more}


REFRACTOR_LADDER = {
    'Green Refractor': 99, 'Purple Refractor': 75, 'Gold Refractor': 50,
    'Mickey Mouse Red and Black Refractor': 28, 'Mickey Mouse Red and Black': 28,
    'Orange Refractor': 25, 'Black Refractor': 10, 'Red Refractor': 5,
}

CHROME_2026 = {
    'file': 'disney-chrome-2026.json',
    'set': {'name': 'Chrome Disney 2026', 'slug': 'chrome-disney-2026', 'language': 'en'},
    'source': 'Topps published checklist (26DNYC_Checklist) and odds sheet (2026 Disney Chrome Odds)',
    'checklist': '26DNYC_Checklist.pdf',
    'odds_file': 'odds/2026_Disney_Chrome_Odds_1.pdf',
    'keep_names': True,  # live since September 2026
    'opens_with': 'BASE',
    'base': 'BASE',
    'name_x': 140,
    'franchise_x': 300,
    'signer_x': (330, 440),
    'skip': r'^(Checklists provided by Topps|product at the time of production)',
    'ignore': ['DISNEY & PIXAR STUDIO ARTIST SKETCH CARDS', 'SKETCH CARDS'],
    'ignore_odds': ['Sketch Cards', 'Disney Interal Artists Sketch', 'Pixar Interal Artists Sketch'],
    'fixes': {'Diamantopoulos Mickey Mouse': ('Diamantopoulos', 'Mickey Mouse')},
    'ladder': REFRACTOR_LADDER,
    # Sold in every box, in hobby only, in value and mega only.
    'anchors': ['Orange Refractor', 'Gold Wave', 'Aqua Mini Diamond'],
    'unnumbered': ['Refractor', 'Prism Refractor', 'Raywave', 'X-Fractor'],
    'sections': {
        'BASE': section('base', 'Base', ['Base Card', 'Base'], 200, runs={
            'Magenta Refractor': 399, 'Pink Refractor': 250, 'Yellow and Green Raywave': 225,
            'Aqua Refractor': 199, 'Purple and Light Green Shimmer Refractor': 175, 'Blue Refractor': 150,
            'Dark Blue and Light Blue Lava': 125, '101 Dalmatians Black and White Shimmer': 101,
            'Pearl Refractor': 30, 'Orange Refractor': 25,
            'Aqua Wave': 199, 'Blue Wave': 150, 'Green Wave': 99, 'Gold Wave': 50,
            'When You Wish Upon a Star Refractor': 15, 'Red Wave': 5,
            'Pink Mini Diamond': 250, 'Aqua Mini Diamond': 199, 'Blue Mini Diamond': 150, 'Green Mini Diamond': 99,
        }),
        'ICONIC MOMENTS': section('iconic-moments', 'Iconic Moments', 'Iconic Moments', 15),
        'BASE CARD IMAGE VARIATIONS': section(
            'image-variations', 'Image Variation', 'Base Card Image Variations', 10,
            base=['Base Speckle'], suffix=' (Image Variation)',
            ladder={'Mickey Mouse Red and Black': 28, 'Orange Speckle': 25, 'Black Speckle': 10, 'Red Speckle': 5}),
        'FUTURE STARS': section('future-stars', 'Future Stars', 'Future Stars', 10),
        'DISNEY CHANNEL': section('disney-channel', 'Disney Channel', 'Disney Channel', 20),
        'DISNEY INK AND PAINT': section('disney-ink-and-paint', 'Disney Ink and Paint', 'Disney Ink and Paint', 10),
        'DARKWING DUCK 35TH ANNIVERSARY': section(
            'darkwing-duck-35th', 'Darkwing Duck 35th Anniversary', 'Darkwing Duck 35th Anniversary', 10),
        'ALICE IN WONDERLAND 75TH ANNIVERSARY': section(
            'alice-75th', 'Alice in Wonderland 75th Anniversary', 'Alice in Wonderland 75th Anniversary', 10),
        'CARS 20TH ANNIVERSARY': section('cars-20th', 'Cars 20th Anniversary', 'Cars 20th Anniversary', 10),
        'MONSTERS, INC. 25TH ANNIVERSARY': section(
            'monsters-inc-25th', 'Monsters, Inc. 25th Anniversary', 'Monsters, Inc. 25th Anniversary', 15),
        'MOANA 10TH ANNIVERSARY': section('moana-10th', 'Moana 10th Anniversary', 'Moana 10th Anniversary', 10),
        'HIGH SCHOOL MUSICAL 20TH ANNIVERSARY': section(
            'hsm-20th', 'High School Musical 20th Anniversary', 'High School Musical 20th Anniversary', 11),
        'WINNIE THE POOH 100TH ANNIVERSARY': section(
            'winnie-the-pooh-100th', 'Winnie the Pooh 100th Anniversary', 'Winnie the Pooh 100th Anniversary', 10,
            base=['Base Speckle Refractor'], runs={'Base Speckle Refractor': 100}),
        'DUMBO 85TH ANNIVERSARY': section(
            'dumbo-85th', 'Dumbo 85th Anniversary', 'Dumbo 85th Anniversary', 1,
            base=['Base Speckle'], runs={'Base Speckle': 85}, franchise='Dumbo'),
        'ART OF DISNEY': section('art-of-disney', 'Art of Disney', 'Art of Disney', 10,
                                 ladder={'Kaleidoscope': 25, 'Shimmer': 10, 'Raywave': 5}),
        'DISNEY REFLECTIONS': section('disney-reflections', 'Disney Reflections', 'Disney Reflections', 5,
                                      ladder={'Kaleidoscope': 25, 'Shimmer': 10, 'Raywave': 5}),
        'MICKEY AND FRIENDS UKIYO-E': section(
            'ukiyo-e', 'Mickey and Friends Ukiyo-e', 'Mickey and Friends Ukiyo-e', 10,
            ladder={'Kaleidoscope': 25, 'Shimmer': 10, 'Raywave': 5}),
        'TRON TEK': section('tron-tek', 'Tron Tek', 'Tron Tek', 10,
                            ladder={'Gold': 50, 'Orange': 25, 'Green': 10, 'Red': 5, 'Black': 1}),
        'SCORCHED': section('scorched', 'Scorched', 'Scorched', 5, base=['Base Speckle']),
        'SUPER STRENGTH CHROME': section(
            'super-strength-chrome', 'Super Strength Chrome', 'Super Strength Chrome', 5, base=['Base Speckle']),
        'HELIX': section('helix', 'Helix', 'Helix', 5),
        'GOLDEN AGE POSTERS': section(
            'golden-age-posters', 'Golden Age Posters', 'Golden Age Posters', 5, base=['Sparkle Base']),
        'TOY STORY 5 FIRST EDITION': section(
            'toy-story-5-first-edition', 'Toy Story 5 First Edition', 'Toy Story 5 First Edition', 5,
            base=['Base Speckle']),
        'LILO & STITCH SHADOWBOX': section(
            'lilo-and-stitch-shadowbox', 'Lilo & Stitch Shadowbox', 'Lilo and Stitch', 7, base=['Base Sparkle']),
        'THE ROSE SHADOWBOX': section(
            'the-rose-shadowbox', 'The Rose Shadowbox', 'The Rose', 1, base=['Base Sparkle']),
        'THE HEART OF TE FITI SHADOWBOX': section(
            'the-heart-of-te-fiti-shadowbox', 'The Heart of Te Fiti Shadowbox', 'The Heart of Te Fiti', 1,
            base=['Base Sparkle'], franchise='Moana'),
        'THE ONE AND ONLY': section('the-one-and-only', 'The One and Only', 'The One And Only', 5),
        'THE ONE AND ONLY WALT': section(
            'the-one-and-only-walt', 'The One and Only Walt', 'The One And Only Walt', 1),
        'MICKEY AND FRIENDS MLB HOME JERSEY SET': section(
            'mlb-home-jersey', MLB, 'Mickey & Friends MLB Home Jersey Set', 30),
        'DISNEY CHROME FACSIMILE AUTOGRAPHS': section(
            'facsimile-autographs', 'Disney Chrome Facsimile Autographs', 'Facsimile Autographs', 15, autograph=True),
        'DISNEY CHROME FACSIMILE DUAL AUTOGRAPHS': section(
            'facsimile-dual-autographs', 'Disney Chrome Facsimile Dual Autographs', 'Dual Facsimile Autographs', 6,
            autograph=True),
        'DISNEY CHROME FACSIMILE TRIPLE AUTOGRAPHS': section(
            'facsimile-triple-autographs', 'Disney Chrome Facsimile Triple Autographs', 'Triple Facsimile Autographs',
            5, autograph=True),
        'DISNEY CHROME FACSIMILE QUAD AUTOGRAPHS': section(
            'facsimile-quad-autographs', 'Disney Chrome Facsimile Quad Autographs', 'Quad Facsimile Autographs', 3,
            autograph=True),
        'AUTHENTIC AUTOGRAPHS': section(
            'authentic-autographs', 'Authentic Autographs', 'Authentic Autographs', 74, layout='signer',
            autograph=True),
        'DISNEY PRINCESS AUTOGRAPHS': section(
            'disney-princess-autographs', 'Disney Princess Autographs', 'Disney Princesses Autographs', 5,
            layout='signer', autograph=True),
        'DISNEY CHANNEL AUTOGRAPH VARIATION': section(
            'disney-channel-autograph-variation', 'Disney Channel Autograph Variation',
            'Disney Channel Autograph Variation', 5, layout='signer', autograph=True),
        'CARS AUTHENTIC AUTOGRAPHS': section(
            'cars-authentic-autographs', 'Cars Authentic Autographs', 'Cars Authentic Autographs', 2,
            layout='signer', autograph=True),
        'DISNEY DUAL AUTOGRAPHS': section(
            'disney-dual-autographs', 'Disney Dual Autographs', 'Disney Dual Autographs', 10,
            layout='signer', autograph=True),
        'DISNEY TRIPLE AUTOGRAPHS': section(
            'disney-triple-autographs', 'Disney Triple Autographs', 'Disney Triple Autographs', 7,
            layout='signer', autograph=True),
        'DISNEY QUAD AUTOGRAPHS': section(
            'disney-quad-autographs', 'Disney Quad Autographs', 'Disney Quad Autographs', 3,
            layout='signer', autograph=True),
    },
}

# The checklist is not on Topps' page, so only what the odds sheet and the
# regular set settle between them is here: the 200 base cards share numbers.
SAPPHIRE_2026 = {
    'file': 'disney-chrome-sapphire-2026.json',
    'set': {'name': 'Chrome Disney Sapphire 2026', 'slug': 'chrome-disney-sapphire-2026', 'language': 'en'},
    'source': 'Topps odds sheet (2026 Topps Chrome Disney Sapphire); base cards from the Chrome Disney 2026 checklist',
    'cards_from': 'disney-chrome-2026.json',
    'odds_file': 'odds/2026_Topps_Chrome_Disney_Sapphire_Odds.pdf',
    'base': 'BASE',
    'only_listed_odds': True,
    'anchors': ['Orange Sapphire'],
    'sections': {
        'BASE': section('base', 'Base', 'Base Card', 200, base=['Blue Sapphire'], runs={
            'Green Sapphire': 99, 'Gold Sapphire': 50, 'White Sapphire': 30, 'Orange Sapphire': 25,
            'Black Sapphire': 10, 'Red Sapphire': 5,
        }),
    },
}

NEON_2026 = {
    'file': 'disney-neon-2026.json',
    'set': {'name': 'Disney Neon 2026', 'slug': 'disney-neon-2026', 'language': 'en'},
    'source': 'Topps published checklist and odds sheet (2026 Topps Disney Neon)',
    'checklist': '2026_Topps_Disney_Neon_Checklist.pdf',
    'odds_file': 'odds/2026_Topps_Disney_Neon_Odds.pdf',
    'base': 'BASE CARDS',
    'name_x': 70,
    'franchise_x': 140,
    'signer_x': (170, 240),
    'skip': r'^\*Checklist subject to change',
    'ignore_odds': ['Sketch Cards'],
    'fixes': {
        # Two cells printed as one.
        'DiamantopoulosMickey Mouse': ('Diamantopoulos', 'Mickey Mouse'),
        'Christopher DanBarnes': ('Christopher Daniel Barnes',),
    },
    'spelling': {'Pink 1/1': 'Pink'},
    'ladder': {
        'Gold': 50, 'Rose Gold': 25, 'Orange': 25, 'Black': 10, 'Red': 5,
        'Gold Refractor': 50, 'Orange Refractor': 25, 'Black Refractor': 10, 'Red Refractor': 5,
        'Gold Wave': 50, 'Orange Wave': 25, 'Black Wave': 10, 'Red Wave': 5,
        'Gold Lava': 50, 'Orange Lava': 25, 'Black Lava': 10, 'Red Lava': 5,
        'Gold Shimmer': 50, 'Black Speckle': 10,
    },
    'anchors': ['Orange Diamante'],
    'unnumbered': ['Rainbow Foilboard', 'Snow Caps', 'Diamante'],
    'sections': {
        'BASE CARDS': section('base', 'Base', 'Base Cards', 200, runs={
            'Green': 199, 'Pink/Green/Blue': 150, 'Purple/Yellow/Blue': 99, 'Gold': 50, 'Orange Diamante': 25,
            'Pink Diamante': 15, 'Black Diamante': 10, 'Red Diamante': 5,
        }),
        'FAMILY FIRST': section('family-first', 'Family First', 'Family First', 35, layout='pair'),
        'FAMILY FIRST RIVALS VARIATION': section(
            'family-first-rivals', 'Family First Rivals Variation', 'Family First Rivals Variation', 35,
            runs={'Base': 99}),
        'PHINEAS AND FERB': section(
            'phineas-and-ferb', 'Phineas and Ferb', 'Phineas and Ferb', 20, franchise='Phineas and Ferb'),
        'MANGA MADNESS': section('manga-madness', 'Manga Madness', 'Manga Madness', 15),
        'A GOOFY MOVIE': section(
            'a-goofy-movie', 'A Goofy Movie 30th Anniversary', 'A Goofy Movie 30th Anniversary', 12,
            franchise='A Goofy Movie'),
        'EPIC MICKEY': section('epic-mickey', 'Epic Mickey', 'Epic Mickey', 25, franchise='Epic Mickey'),
        'THE MUPPETS PUZZLE': section(
            'the-muppets-puzzle', 'The Muppets Puzzle', 'The Muppets Puzzle', 21, franchise='The Muppets'),
        'NEON PETG LIGHTS': section('neon-petg-lights', 'Neon PETG Lights', 'Neon PETG Lights', 25),
        'MICKEY SHORTS SHORT PRINTS': section(
            'mickey-shorts', 'Mickey Shorts Short Prints', 'Mickey Shorts Short Prints', 23, base=['Wave'],
            franchise='Mickey Shorts'),
        'MAGIC CARPET RIDE': section(
            'magic-carpet-ride', 'Magic Carpet Ride', 'Magic Carpet Acetate Card', 1, franchise='Aladdin'),
        'NEON VILLAINS INSERT': section(
            'neon-villains', 'Neon Villains', 'Neon Villains', 7, base=['Lava'], runs={'Lava': 99}),
        'CHROME NEON ETCH': section(
            'chrome-neon-etch', 'Chrome Neon Etch', 'Chrome Neon Etch', 100,
            runs={'Refractor': 199, 'Green Lazer': 99}),
        'MICKEY MOUSE COMIC CUTS': section(
            'mickey-mouse-comic-cuts', 'Mickey Mouse Comic Cuts', 'Mickey Mouse Comic Cuts', 1, layout='signer',
            memorabilia=True),
        'SCROOGES MONEY BIN': section(
            'scrooges-money-bin', "Scrooge's Money Bin", "Scrooge's Money Bin", 1, layout='signer',
            memorabilia=True),
        'SCROOGES MONEY BIN CUT SIG VARIATION': section(
            'scrooges-money-bin-cut-signature', "Scrooge's Money Bin Cut Signature",
            "Scrooge's Money Bin Cut Sig Variation", 1, layout='signer', autograph=True),
        'TOPPS NEON AUTOGRAPHS PETG': section(
            'neon-autographs-petg', 'Topps Neon Autographs PETG', 'Topps Neon Autographs PETG', 30, layout='signer',
            autograph=True, runs={'Pink': 1}),
        'PHINEAS AND FERB AUTOGRAPH VARIATION': section(
            'phineas-and-ferb-autographs', 'Phineas and Ferb Autograph Variation', 'Phineas and Ferb Auto Variation',
            7, layout='signer', autograph=True, franchise='Phineas and Ferb'),
        'A GOOFY MOVIE AUTOGRAPH VARIATION': section(
            'a-goofy-movie-autographs', 'A Goofy Movie Autograph Variation',
            'A Goofy Movie 30th Anniversary Auto Variation', 6, layout='signer', autograph=True,
            franchise='A Goofy Movie'),
        'MICKEY SHORTS SHORT PRINTS AUTOGRAPH VARIATION': section(
            'mickey-shorts-autographs', 'Mickey Shorts Autograph Variation',
            'Mickey Shorts Short Prints Auto Variation', 7, layout='signer', autograph=True,
            franchise='Mickey Shorts'),
        'MICKEY SHORTS SHORT PRINTS DUAL AUTOGRAPH VARIATION': section(
            'mickey-shorts-dual-autographs', 'Mickey Shorts Dual Autographs', 'Mickey Shorts Dual Autograph', 10,
            layout='signer', autograph=True, franchise='Mickey Shorts'),
        'TRIPLE BOOKLET SUPERFRACTOR AUTOGRAPH CARD': section(
            'triple-booklet-autographs', 'Triple Booklet Autographs', 'Triple Booklet', 11, layout='signer',
            autograph=True),
        'CHROME NEON ETCH AUTOGRAPHS': section(
            'chrome-neon-etch-autographs', 'Chrome Neon Etch Autographs', 'Chrome Neon Etch Autos', 60,
            layout='signer', autograph=True),
    },
}

CHROME_2025 = {
    'file': 'disney-chrome-2025.json',
    'set': {'name': 'Chrome Disney 2025', 'slug': 'chrome-disney-2025', 'language': 'en'},
    'source': 'Topps published checklist (2025 Disney Chrome) and odds sheet (2025 Topps Disney Chrome Odds)',
    'checklist': '2025_Disney_Chrome_Checklist.pdf',
    'odds_file': 'odds/2025_Topps_Disney_Chrome_Odds.pdf',
    'base': 'BASE',
    'name_x': 100,
    'franchise_x': 360,
    'skip': r'^(DISNEY CHROME 2025|CHECKLIST|INSERTS|AUTHENTIC AUTOGRAPH CARDS)$',
    'ignore': ['SKETCH CARDS (HOBBY EXCLUSIVE)', 'SKETCH CARD ARTISTS'],
    'ignore_odds': ['COMMON INSERTS', 'DISNEY CHROME 2025 SKETCH CARDS'],
    'anchors': ['Orange Refractor', 'Gold Wave'],
    'unnumbered': ['Refractor', 'Prism Refractor', 'Yellow Mini Diamond', 'Mini Diamond'],
    'sections': {
        'BASE': section('base', 'Base', 'BASE CARDS', 200, implied_base=True),
        # "Common inserts" share one base-version line for all six themes.
        'DISNEY ICONS': section('disney-icons', 'Disney Icons', 'DISNEY ICONS', 40, implied_base=True),
        'ICONIC MOMENTS': section('iconic-moments', 'Iconic Moments', 'ICONIC MOMENTS', 20, implied_base=True),
        'FUTURE STARS': section('future-stars', 'Future Stars', 'FUTURE STARS', 10, implied_base=True),
        'PLUTO 95TH ANNIVERSARY': section(
            'pluto-95th', 'Pluto 95th Anniversary', 'PLUTO 95TH ANNIVERSARY', 10, implied_base=True),
        "THE EMPEROR'S NEW GROOVE 25TH ANNIVERSARY": section(
            'emperors-new-groove-25th', "The Emperor's New Groove 25th Anniversary",
            "THE EMPEROR'S NEW GROOVE 25TH ANNIVERSARY", 10, implied_base=True),
        'POCAHONTAS 30TH ANNIVERSARY': section(
            'pocahontas-30th', 'Pocahontas 30th Anniversary', 'POCAHONTAS 30TH ANNIVERSARY', 8, implied_base=True),
        'CHICKEN LITTLE 20TH ANNIVERSARY (VALUE BOX EXCLUSIVE)': section(
            'chicken-little-20th', 'Chicken Little 20th Anniversary', 'CHICKEN LITTLE 20th ANNIVERSARY', 10),
        'ZOOTOPIA ICONS (MEGA BOX EXCLUSIVE)': section(
            'zootopia-icons', 'Zootopia Icons', 'ZOOTOPIA ICONS', 8, franchise='Zootopia'),
        'LADY AND THE TRAMP 70TH ANNIVERSARY': section(
            'lady-and-the-tramp-70th', 'Lady and the Tramp 70th Anniversary', 'LADY AND THE TRAMP 70TH ANNIVERSARY',
            10),
        'BASE CARD IMAGE VARIATIONS': section(
            'image-variations', 'Image Variation', 'BASE CARD IMAGE VARIATIONS', 20, base=['Speckle'],
            suffix=' (Image Variation)'),
        'ELIO FIRST EDITION': section(
            'elio-first-edition', 'Elio First Edition', 'ELIO FIRST EDITION', 8, base=['Speckle'], franchise='Elio'),
        'SCORCHED': section('scorched', 'Scorched', 'SCORCHED', 5, base=['Speckle']),
        'DISNEY VILLAINS': section('disney-villains', 'Disney Villains', 'DISNEY VILLAINS', 5, base=['Speckle']),
        'MICKEY AND FRIENDS MLB HOME JERSEY SET': section(
            'mlb-home-jersey', MLB, 'MICKEY AND FRIENDS MLB HOME JERSEY SET', 30),
        'SUPER STRENGTH CHROME (HOBBY EXCLUSIVE)': section(
            'super-strength-chrome', 'Super Strength Chrome', 'SUPER STRENGTH CHROME', 5, base=['Speckle']),
        'PINOCCHIO 85TH ANNIVERSARY (HOBBY EXCLUSIVE)': section(
            'pinocchio-85th', 'Pinocchio 85th Anniversary', 'PINOCCHIO 85TH ANNIVERSARY', 1, base=['Base Speckle']),
        'CASA MADRIGAL (HOBBY EXCLUSIVE)': section(
            'casa-madrigal', 'Casa Madrigal', 'CASA MADRIGAL', 8, base=['Speckle'], franchise='Encanto'),
        'MAGICAL MICKEY (HOBBY EXCLUSIVE)': section(
            'magical-mickey', 'Magical Mickey', 'MAGICAL MICKEY', 1, base=['Speckle']),
        'THE GLASS SLIPPER (HOBBY EXCLUSIVE)': section(
            'the-glass-slipper', 'The Glass Slipper', 'THE GLASS SLIPPER', 1, base=['Speckle'],
            franchise='Cinderella'),
        'AIR DISNEY (HOBBY EXCLUSIVE)': section('air-disney', 'Air Disney', 'AIR DISNEY', 10, base=['Speckle']),
        'THE ONE AND ONLY': section('the-one-and-only', 'The One and Only', 'THE ONE AND ONLY', 5),
        'THE ONE AND ONLY WALT': section(
            'the-one-and-only-walt', 'The One and Only Walt', 'THE ONE AND ONLY WALT', 1),
        'DISNEY REFLECTIONS (HOBBY EXCLUSIVE)': section(
            'disney-reflections', 'Disney Reflections', 'DISNEY REFLECTIONS', 5),
        'DISNEY CHROME 2025 FACSIMILE AUTOGRAPHS': section(
            'facsimile-autographs', 'Disney Chrome Facsimile Autographs', 'DISNEY CHROME 2025 FACSIMILE AUTOGRAPHS',
            15, autograph=True),
        'DISNEY CHROME 2025 DUAL FACSIMILE AUTOGRAPHS': section(
            'facsimile-dual-autographs', 'Disney Chrome Facsimile Dual Autographs',
            'DISNEY CHROME 2025 DUAL FACSIMILE AUTOGRAPHS', 5, autograph=True),
        'DISNEY CHROME 2025 TRIPLE FACSIMILE AUTOGRAPHS': section(
            'facsimile-triple-autographs', 'Disney Chrome Facsimile Triple Autographs',
            'DISNEY CHROME 2025 TRIPLE FACSIMILE AUTOGRAPHS', 5, autograph=True),
        'DISNEY CHROME 2025 QUAD FACSIMILE AUTOGRAPHS': section(
            'facsimile-quad-autographs', 'Disney Chrome Facsimile Quad Autographs',
            'DISNEY CHROME 2025 QUAD FACSIMILE AUTOGRAPH', 1, autograph=True),
        'DISNEY CHROME 2025 AUTHENTIC AUTOGRAPHS': section(
            'authentic-autographs', 'Authentic Autographs', 'DISNEY CHROME 2025 AUTHENTIC AUTOGRAPHS', 30,
            layout='signer', autograph=True),
    },
}

SAPPHIRE_2025 = {
    'file': 'disney-chrome-sapphire-2025.json',
    'set': {'name': 'Chrome Disney Sapphire 2025', 'slug': 'chrome-disney-sapphire-2025', 'language': 'en'},
    'source': 'Topps published checklist and odds sheet (2025 Disney Chrome Sapphire)',
    'checklist': '2025_Disney_Chrome_Sapphire_Checklist.pdf',
    'odds_file': 'odds/2025_Disney_Chrome_Sapphire_Odds.pdf',
    'base': 'BASE',
    'name_x': 100,
    'franchise_x': 360,
    'skip': r'^(DISNEY CHROME 2025|SAPPHIRE EDITION|CHECKLIST|INSERTS|SAPPHIRE-EXCLUSIVE INSERTS'
            r'|AUTHENTIC AUTOGRAPH CARDS)$',
    'ignore': ['SKETCH CARDS', 'SKETCH CARD ARTISTS:'],
    'ignore_odds': ['SKETCH CARDS'],
    # Not printed on the sheet. The same colours carry these runs in 2026, and
    # each one agrees with its odds against the one-of-one Padparadscha.
    'ladder': {'Green Sapphire': 99, 'Gold Sapphire': 50, 'Orange Sapphire': 25, 'Purple Sapphire': 15,
               'Black Sapphire': 10, 'Red Sapphire': 5},
    'anchors': ['Padparadscha Sapphire'],
    'sections': {
        'BASE': section('base', 'Base', 'BASE CARDS', 200, implied_base=True, runs={'Padparadscha Sapphire': 1}),
        'MICKEY AND FRIENDS MLB HOME JERSEY SET - SAPPHIRE EDITION': section(
            'mlb-home-jersey', MLB, [], 30, implied_base=True),
        'DISNEY CHROME 2025 FACSIMILE AUTOGRAPHS - SAPPHIRE EDITION': section(
            'facsimile-autographs', 'Disney Chrome Facsimile Autographs', 'DISNEY SAPPHIRE FACSIMILES', 15,
            autograph=True),
        'DISNEY CHROME 2025 DUAL FACSIMILE AUTOGRAPHS - SAPPHIRE EDITION': section(
            'facsimile-dual-autographs', 'Disney Chrome Facsimile Dual Autographs', 'DISNEY SAPPHIRE DUAL FACSIMILES',
            5, autograph=True),
        'DISNEY CHROME 2025 TRIPLE FACSIMILE AUTOGRAPHS - SAPPHIRE EDITION': section(
            'facsimile-triple-autographs', 'Disney Chrome Facsimile Triple Autographs',
            'DISNEY SAPPHIRE TRIPLE FACSIMILES', 5, autograph=True),
        'DISNEY CHROME 2025 QUAD FACSIMILE AUTOGRAPH - SAPPHIRE EDITION': section(
            'facsimile-quad-autographs', 'Disney Chrome Facsimile Quad Autographs', 'DISNEY SAPPHIRE QUAD FACSIMILE',
            1, autograph=True),
        'SAPPHIRE SELECTIONS': section(
            'sapphire-selections', 'Sapphire Selections', 'SAPPHIRE SELECTIONS', 10, base=['Base Blue Sapphire']),
        'CINDERELLA 75TH ANNIVERSARY': section(
            'cinderella-75th', 'Cinderella 75th Anniversary', 'CINDERELLA 75th ANNIVERSARY', 10,
            base=['Base Blue Sapphire'], franchise='Cinderella'),
        'DISNEY CHROME 2025 AUTHENTIC AUTOGRAPHS - SAPPHIRE EDITION': section(
            'authentic-autographs', 'Authentic Autographs', 'AUTHENTIC AUTOGRAPHS', 30, layout='signer',
            base=['Base Blue Sapphire'], autograph=True),
    },
}

PRODUCTS = {
    'chrome-disney-2026': CHROME_2026,
    'chrome-disney-sapphire-2026': SAPPHIRE_2026,
    'disney-neon-2026': NEON_2026,
    'chrome-disney-2025': CHROME_2025,
    'chrome-disney-sapphire-2025': SAPPHIRE_2025,
}
