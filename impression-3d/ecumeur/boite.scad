// Petit boîtier du capteur de l'écumeur (flotteur du godet) : dessous collé au silicone sur une surface horizontale de l'écumeur,
// câble du capteur (3 mm) par un côté, embase GX-12 vissée dans le couvercle clipsé, sur le dessus.
// variante = "refuge" : même boîtier pour le trop-plein du refuge, dos collé sur la paroi extérieure, prise vers le haut, câble de 2 mm
// par le côté droit (vu de face), en bas. Même couvercle.
//
// Rendu des STL : make impression-3d → ecumeur/stl/
// piece = "boite" (ouverture en haut) | "couvercle" | "ouvert" | "tout" (posé sur l'écumeur).
// Repère : fond à coller en z = 0, ouverture en z = corps_h, câble en y-, encoche en y+.

piece = "tout";
variante = "ecumeur";   // "ecumeur" (à plat) | "refuge" (contre une paroi)
$fn = 64;
noir  = "#2A2A2A";
rouge = "#C81E1E";

/* [Connecteur et câble] */
gx_trou = 12.2;         // filetage M12 + jeu (comme les autres boîtiers)
gx_ecrou = 16.2;        // écrou de l'embase, sur les angles
gx_arriere = 14.1;      // embase derrière sa collerette : filetage 9,1 + cosses 5 (plans Olimex et Nikom)
sous_cosses = 2.9;      // place sous les cosses pour les soudures et les fils
cable = variante == "refuge" ? 2 : 3;
jeu_fil = 0.4;          // sur le diamètre

/* [Boîte] */
cote = 17;              // côté de la cavité carrée
t = 1.6;                // parois
r_ext = 3;
chanfrein = 0.6;
rainure = [1.2, 0.6];   // dessous à coller : largeur, profondeur

/* [Couvercle] */
cv_ep = 2;              // plaque serrée par l'écrou
languette = [1.1, 3.4]; // épaisseur, hauteur des 4 languettes, dans les coins
jeu = 0.15;
clip = 0.45;            // saillie de l'ergot (0,3 de serrage par côté)

ext = cote + 2 * t;
cavite_h = gx_arriere - cv_ep + sous_cosses;
corps_h = t + cavite_h;
d_cable = cable + jeu_fil;
cable_z = t + 0.4 + d_cable / 2;         // au ras du fond, sous le corps de l'embase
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
    // câble : goutte tronquée (sans support), entrée évasée
    rotate(variante == "refuge" ? -90 : 0) translate([0, -ext / 2, cable_z]) rotate([90, 0, 0]) {
        translate([0, 0, -t - 1]) linear_extrude(t + 2) {
            circle(d = d_cable);
            intersection() { rotate(45) square(d_cable / 2); translate([-d_cable, 0]) square([2 * d_cable, d_cable / 2 * 1.15]); }
        }
        translate([0, 0, -0.5]) cylinder(d1 = d_cable, d2 = d_cable + 1, h = 0.51);
    }
    ergots([0, clip + 0.15, 0.6]);
    // face à coller (dessous, ou dos en y- pour le refuge) : rainures pour le silicone ; devant : encoche pour ouvrir à l'ongle
    for (i = [-1.5 : 1 : 1.5]) if (variante == "refuge")
        translate([i * 4 - rainure[0] / 2, -ext / 2 - 0.01, 3]) cube([rainure[0], rainure[1], corps_h - 6]);
    else translate([i * 4 - rainure[0] / 2, -ext / 2 + 3, -0.01]) cube([rainure[0], ext - 6, rainure[1]]);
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
    color("Silver") translate([0, 0, corps_h + cv_ep]) { cylinder(d = 15, h = 1.5); cylinder(d = 12.8, h = 6.5); }
    color("Silver") translate([0, 0, corps_h - 2]) cylinder(d = gx_ecrou, h = 2, $fn = 6);
    color("Silver") translate([0, 0, corps_h + cv_ep - 9.1]) cylinder(d = 11.8, h = 9.2);
    color("Gold") for (a = [45 : 90 : 315]) rotate(a) translate([2.6, 0, corps_h + cv_ep - gx_arriere]) cylinder(d = 1.5, h = 6);
}

if (piece == "boite") boite();
else if (piece == "couvercle") rotate([180, 0, 0]) translate([0, 0, -corps_h - cv_ep]) couvercle();
else if (piece == "collision") intersection() { boite(); translate([0, 0, 0.02]) couvercle(); }             // doit être vide
else if (piece == "collision_gx") intersection() { union() { boite(); couvercle(); } gx(); }                 // doit être vide
else if (piece == "ouvert") { color(noir) boite(); translate([0, 0, 17]) { color(rouge) couvercle(); gx(); } }
else if (variante == "refuge") {
    translate([0, ext / 2, 0]) {
        color(noir) boite();
        color(rouge) couvercle();
        gx();
        color("WhiteSmoke") translate([-ext / 2 + t + 1, 0, cable_z]) rotate([0, -90, 0]) cylinder(d = cable, h = 24);
    }
    color("LightBlue", 0.35) translate([-34, -5, -22]) cube([60, 5, 65]);
}
else {
    color(noir) boite();
    color(rouge) couvercle();
    gx();
    color("DimGray") translate([0, -ext / 2 + t + 1, cable_z]) rotate([90, 0, 0]) cylinder(d = cable, h = 28);
    color("LightBlue", 0.35) translate([-26, -32, -4]) cube([52, 56, 4]);
}

// ---------------------------------------------------------------- vérifications
assert(gx_ecrou + 0.6 <= cote, "écrou de l'embase trop large pour la boîte");
assert(cable_z + d_cable / 2 * 1.15 <= corps_h + cv_ep - 9.1 - 0.5, "le câble touche le corps de l'embase");
assert(cote / 2 - 1.5 - lg_y >= 2, "languettes du couvercle trop courtes");
echo(encombrement = [ext, ext, corps_h + cv_ep], cavite = [cote, cote, cavite_h], languette_l = cote / 2 - lg_y);
