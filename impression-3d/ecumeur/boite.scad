// Petit boîtier du capteur de l'écumeur (flotteur du godet) : dos collé au silicone sur l'écumeur, câble du capteur (3 mm) par
// le dessus, embase GX-12 vissée dans le couvercle clipsé, en dessous (les gouttes ne stagnent pas sur la prise).
//
// Rendu des STL : make impression-3d → ecumeur/stl/
// piece = "boite" (ouverture en haut) | "couvercle" | "ouvert" | "tout" (posé sur l'écumeur).
// Repère (sens d'impression) : fond en z = 0, ouverture en z = corps_h, dos à coller en y-. Monté : retourné.

piece = "tout";
$fn = 64;
noir  = "#2A2A2A";
rouge = "#C81E1E";

/* [Connecteur et câble] */
gx_trou = 12.2;         // filetage M12 + jeu (comme les autres boîtiers)
gx_ecrou = 16.2;        // écrou de l'embase, sur les angles
gx_derriere = 22;       // embase sous la plaque : écrou, corps, cosses et boucle des fils
cable = 3;
jeu_fil = 0.4;          // sur le diamètre

/* [Boîte] */
cote = 17;              // côté de la cavité carrée
t = 1.6;                // parois
r_ext = 3;
chanfrein = 0.6;
rainure = [1.2, 0.6];   // dos à coller : largeur, profondeur

/* [Couvercle] */
cv_ep = 3;              // plaque serrée par l'écrou
languette = [1.1, 3.4]; // épaisseur, hauteur des 4 languettes, dans les coins
jeu = 0.15;
clip = 0.45;            // saillie de l'ergot (0,3 de serrage par côté)

ext = cote + 2 * t;
corps_h = t + gx_derriere;
d_cable = cable + jeu_fil;
// les languettes laissent passer l'écrou : début (en y) dans chaque coin
lg_x = cote / 2 - jeu - languette[0];
lg_y = sqrt(pow(gx_ecrou / 2 + 0.2, 2) - pow(lg_x, 2));

module carre(c, r) offset(r = r) square(c - 2 * r, center = true);
module ergots(s) for (x = [-1, 1], y = [-1, 1]) translate([x * (cote / 2 - s[0]), y * (lg_y + cote / 2 - 1.5) / 2, corps_h - 2.2])
    rotate([90, 0, x > 0 ? 0 : 180]) linear_extrude(cote / 2 - 1.5 - lg_y + s[2], center = true)
        polygon([[-0.3, -s[1]], [0, -s[1]], [s[1], 0], [0, s[1]], [-0.3, s[1]]]);

module boite() difference() {
    hull() {
        linear_extrude(0.01) carre(ext - 2 * chanfrein, r_ext - chanfrein);
        translate([0, 0, chanfrein]) linear_extrude(corps_h - chanfrein) carre(ext, r_ext);
    }
    translate([0, 0, t]) linear_extrude(corps_h) carre(cote, 1.5);
    translate([0, 0, -1]) cylinder(d = d_cable, h = t + 2);
    translate([0, 0, -0.01]) cylinder(d1 = d_cable + 1, d2 = d_cable, h = 0.5);
    ergots([0, clip + 0.15, 0.6]);
    // dos : rainures pour le silicone ; devant : encoche pour ouvrir à l'ongle
    for (i = [-1.5 : 1 : 1.5]) translate([i * 4 - rainure[0] / 2, -ext / 2 - 0.01, 3]) cube([rainure[0], rainure[1], corps_h - 6]);
    translate([0, ext / 2 + 0.6, corps_h]) scale([5, 1.4, 0.9]) sphere(r = 1);
}

module couvercle() difference() {
    union() {
        translate([0, 0, corps_h]) hull() {
            linear_extrude(cv_ep - 0.8) carre(ext, r_ext);
            linear_extrude(cv_ep) carre(ext - 1.6, r_ext - 0.8);
        }
        translate([0, 0, corps_h - languette[1]]) linear_extrude(languette[1] + 0.1) intersection() {
            carre(cote - 2 * jeu, 1.5 - jeu);
            for (x = [-1, 1], y = [-1, 1]) translate([x > 0 ? lg_x : -lg_x - 5, y > 0 ? lg_y : -lg_y - 10]) square([5, 10]);
        }
        ergots([jeu, clip, 0]);
    }
    translate([0, 0, corps_h - 1]) cylinder(d = gx_trou, h = cv_ep + 2);
}

module gx() {           // embase et fiche schématiques
    color("Silver") translate([0, 0, corps_h + cv_ep]) { cylinder(d = 15.5, h = 2); cylinder(d = 11.8, h = 7); }
    color("Silver") translate([0, 0, corps_h - 2]) cylinder(d = gx_ecrou, h = 2, $fn = 6);
    color("Silver") translate([0, 0, corps_h - 12]) cylinder(d = 10, h = 14);
}
module monte() translate([0, ext / 2, 0]) rotate([0, 180, 0]) children();

if (piece == "boite") boite();
else if (piece == "couvercle") rotate([180, 0, 0]) translate([0, 0, -corps_h - cv_ep]) couvercle();
else if (piece == "collision") intersection() { boite(); translate([0, 0, 0.02]) couvercle(); }             // doit être vide
else if (piece == "collision_gx") intersection() { union() { boite(); couvercle(); } gx(); }                 // doit être vide
else if (piece == "ouvert") monte() { color(noir) boite(); translate([0, 0, 13]) { color(rouge) couvercle(); gx(); } }
else {
    monte() { color(noir) boite(); color(rouge) couvercle(); gx(); color("DimGray") translate([0, 0, -25]) cylinder(d = cable, h = 28); }
    color("LightBlue", 0.35) translate([-30, -4, -45]) cube([60, 4, 70]);
}

// ---------------------------------------------------------------- vérifications
assert(gx_ecrou + 0.6 <= cote, "écrou de l'embase trop large pour la boîte");
assert(cote / 2 - 1.5 - lg_y >= 2, "languettes du couvercle trop courtes");
echo(encombrement = [ext, ext, corps_h + cv_ep], cavite = [cote, cote, gx_derriere], languette_l = cote / 2 - lg_y);
