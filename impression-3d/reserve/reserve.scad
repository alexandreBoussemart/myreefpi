// Équerre du flotteur de la réserve d'eau osmosée, collée au silicone contre la vitre (rien d'autre pour la fixer).
//
// Une plaque (dos plat, 4 rainures où le silicone s'accroche) et une tablette au bout arrondi, percée pour le filetage
// M10 : le flotteur pend dessous, l'écrou plastique se serre dessus. Toutes les arêtes sont arrondies, congé dans l'angle.
// Même flotteur que l'osmolateur (Ø 25, filetage M10). D'une seule pièce, imprimée le dos sur le plateau, sans support.
//
// Rendu du STL : make impression-3d → reserve/stl/
// piece = "support" | "tout" (posé sur la vitre avec un flotteur schématique).
// Repère : x en largeur, y vers l'eau (vitre à y = 0), z vers le haut (dessous de la tablette à z = 0).

piece = "tout";
$fn = 96;
rouge = "#C81E1E";

/* [Capteur] */
filetage_d = 10.6;      // passage du filetage M10
flotteur_d = 25;
ecrou_d = 19.6;         // écrou de 17 mm sur plats, mesuré sur les angles
capteur_y = 20;         // axe du flotteur devant la vitre (7,5 mm entre le flotteur et la vitre)

/* [Équerre] */
l = 36;                 // largeur
h = 48;                 // hauteur de la plaque collée
ep = 4;
coin = 12;              // coins du haut de la plaque
arrondi = 1.4;          // arrondi de toutes les arêtes
conge = 6;              // congé entre la plaque et la tablette
rainure = [1.6, 0.8];   // rainures du dos : largeur, profondeur

module profil_x(w) { translate([-w / 2, 0, 0]) multmatrix([[0, 0, 1, 0], [1, 0, 0, 0], [0, 1, 0, 0]]) linear_extrude(w) children(); }
module face(e) { multmatrix([[1, 0, 0, 0], [0, 0, 1, 0], [0, 1, 0, 0]]) linear_extrude(e) children(); }

// pièce rétrécie de l'arrondi, qu'une sphère regonfle : arêtes et congé arrondis partout
module ame() {
    a = arrondi; w = l - 2 * a; rc = conge + a; e = ep - a;
    translate([0, -5, 0]) face(5 + e) hull() {                                   // plaque
        translate([-w / 2, a]) square([w, 1]);
        for (s = [-1, 1]) translate([s * (l / 2 - coin), h - coin]) circle(r = coin - a);
    }
    translate([0, 0, a]) linear_extrude(ep - 2 * a) hull() {                     // tablette
        translate([-w / 2, 0]) square([w, 1]);
        translate([0, capteur_y]) circle(d = w);
    }
    profil_x(w) difference() {                                                   // congé
        translate([e - 0.01, e - 0.01]) square(rc);
        translate([e + rc, e + rc]) circle(r = rc);
    }
}

module support() difference() {
    intersection() {
        minkowski() { ame(); sphere(r = arrondi, $fn = 24); }
        translate([-100, 0, -10]) cube([200, 100, 200]);                         // dos plat
    }
    // passage du filetage, en goutte tronquée vers l'avant (haut d'impression) : cachée sous l'écrou
    translate([0, capteur_y, -1]) linear_extrude(ep + 2) {
        circle(d = filetage_d);
        intersection() { rotate(45) square(filetage_d / 2); translate([-10, 0]) square([20, filetage_d / 2 + 0.7]); }
    }
    for (z = [9 : 9 : 36]) translate([-l / 2 + 5, -0.01, z]) cube([l - 10, rainure[1], rainure[0]]);
}

module capteur_fantome() {
    color("WhiteSmoke") {
        translate([0, 0, ep]) cylinder(d = 10, h = 12);
        translate([0, 0, ep]) cylinder(d = ecrou_d, h = 6, $fn = 6);
        translate([0, 0, -6]) cylinder(d = 16, h = 6, $fn = 6);
        translate([0, 0, -22]) cylinder(d = 8, h = 16);
        translate([0, 0, -46]) cylinder(d = flotteur_d, h = 25);
    }
    color("Gold") translate([0, 0, ep + 12]) cylinder(d = 2.5, h = 30);
}

if (piece == "support") rotate([90, 0, 0]) support();       // dos sur le plateau
else {
    color(rouge) support();
    translate([0, capteur_y, 0]) capteur_fantome();
    color("LightBlue", 0.3) translate([-50, -8, -60]) cube([100, 7.9, 130]);
}

// ---------------------------------------------------------------- vérifications
assert(capteur_y - flotteur_d / 2 >= 5, "flotteur trop près de la vitre");
assert(capteur_y - ecrou_d / 2 >= ep + conge, "l'écrou touche le congé");
