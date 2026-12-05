package com.pangaevents.app;

/**
 * The website's sample invitation catalogue (app/Support/LandingDesigns.php):
 * slug, occasion, sample name and original artwork size. Images are the website's
 * own public/assets/workflow-01 files, bundled under assets/designs/.
 */
public final class Designs {
    public static final class Card {
        public final String slug;
        public final String occasion;
        public final String name;
        public final int width;
        public final int height;

        Card(String slug, String occasion, String name, int width, int height) {
            this.slug = slug;
            this.occasion = occasion;
            this.name = name;
            this.width = width;
            this.height = height;
        }

        public String thumb() { return "designs/" + slug + "-thumb.webp"; }
        public String full() { return "designs/" + slug + ".webp"; }
    }

    public static final String OWN = "own";

    public static final Card[] CARDS = {
        new Card("peach-peonies", "weddings", "Irene & Ayo", 1066, 1600),
        new Card("garden-portrait", "weddings", "Dalia & Evan", 1204, 1600),
        new Card("rose-sendoff", "send_offs", "Zuri", 930, 1302),
        new Card("ivory-botanicals", "weddings", "Amina & Juma", 892, 1296),
        new Card("evening-gold", "weddings", "Brian & Grace", 1500, 1266),
        new Card("silver-moments", "weddings", "Imani & Theo", 1135, 1600),
        new Card("white-orchids", "send_offs", "Leila", 1040, 1302),
        new Card("apricot-vows", "weddings", "Malaika & Kito", 1241, 934),
        new Card("harbour-evening", "weddings", "Rehema & Sami", 1599, 1599),
        new Card("blue-porcelain", "send_offs", "Tunu", 1272, 1012),
        new Card("copper-leaves", "weddings", "Tulia & Joel", 845, 1183),
        new Card("sapphire-lace", "weddings", "Amani & Salma", 1241, 945),
        new Card("amber-roses", "send_offs", "Adia", 1129, 1600),
        new Card("lily-script", "weddings", "Nuru & Elias", 1136, 1600),
        new Card("copper-kitchen", "kitchen", "Farida", 1600, 1193),
        new Card("pampas-roses", "weddings", "Amara & Leon", 627, 943),
        new Card("gilded-soiree", "send_offs", "Elina", 1600, 1080),
        new Card("garnet-mandala", "weddings", "Zawadi & Enzi", 1123, 1567),
        new Card("sage-arch", "weddings", "Kesia & Ezra", 1058, 1600),
        new Card("blush-gala", "ladies_gala", "Nia", 1131, 1600),
        new Card("champagne-piano", "weddings", "Maya & Kelvin", 1166, 1349),
        new Card("pearl-promise", "weddings", "Sifa & David", 1600, 1259),
        new Card("terracotta-pampas", "weddings", "Lulu & Denis", 1121, 1600),
        new Card("golden-lilies", "weddings", "Neema & Luca", 1143, 1600),
        new Card("umber-bloom", "weddings", "Talia & Daniel", 1332, 1599),
        new Card("sage-heirloom", "weddings", "Tessa & Malik", 2400, 3360),
        new Card("pressed-petals", "weddings", "Pendo & Jonas", 1240, 1748),
    };

    private Designs() {}

    public static int indexOf(String slug) {
        for (int i = 0; i < CARDS.length; i++) {
            if (CARDS[i].slug.equals(slug)) {
                return i;
            }
        }
        return -1;
    }

    public static Card find(String slug) {
        int index = indexOf(slug);
        return index < 0 ? null : CARDS[index];
    }

    /** A design value the backend accepts: a catalogue slug or "own". */
    public static boolean isValidChoice(String value) {
        return OWN.equals(value) || indexOf(value) >= 0;
    }
}
