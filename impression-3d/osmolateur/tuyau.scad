// Support du tuyau de l'osmolateur (Ø 7 mm extérieur), à cheval sur la vitre de 8 mm de la décante : le tuyau s'enfonce de face
// dans un clip vertical côté eau et y coulisse en forçant un peu, pour régler la hauteur du bout.
//
// Le bout du tuyau doit rester au-dessus de l'eau : plongé dedans, il peut siphonner.
//
// Rendu des STL : make impression-3d → osmolateur/stl/
// piece = "support" (imprimé tête en bas, le dessus sur le plateau, sans support) | "tout" (posé sur la vitre).
// Repère : x en largeur, vitre de y = -g à 0, eau en y+, z = 0 sur le haut de la vitre.

piece = "tout";
$fn = 72;
noir = "#1E1E1E";

/* [Vitre et tuyau] */
vitre = 8;
jeu_vitre = 0.3;
tuyau = 7;              // diamètre extérieur
serrage = 0.2;          // trou plus petit que le tuyau : il ne descend pas tout seul
ouverture = 5.4;        // entrée du clip

/* [Pièce] */
largeur = 18;
ep = 3.5;               // pattes
pont = 3;               // au-dessus de la vitre
patte_eau = 65;
patte_ext = 25;
ep_clip = 2.2;
bosse = 0.5;            // serrage sur la vitre
chanfrein = 1;

g = vitre + jeu_vitre;
rc = (tuyau - serrage) / 2;
clip_y = ep - 1.5 + rc;                 // 2 mm de matière derrière le tuyau
haut = pont + patte_eau;

module en_x(h) { translate([-h / 2, 0, 0]) multmatrix([[0, 0, 1, 0], [1, 0, 0, 0], [0, 1, 0, 0]]) linear_extrude(h) children(); }
module adouci(r) { offset(r = r) offset(delta = -r) children(); }

// vue de dessus : pince arrondie + clip raccordé par des congés
module plan() adouci(0.6) difference() {
    offset(r = -3) offset(delta = 3) {
        translate([0, (ep - g - ep) / 2]) adouci(2.5) square([largeur, g + 2 * ep], center = true);
        translate([0, clip_y]) circle(r = rc + ep_clip);
    }
    translate([0, clip_y]) { circle(r = rc); entree(); }
}
module entree() {       // ouverture à lèvres évasées
    r = rc + ep_clip;
    polygon([[-ouverture / 2, 0], [ouverture / 2, 0], [ouverture / 2, rc * 0.75], [ouverture / 2 + 2, r + 0.5], [-ouverture / 2 - 2, r + 0.5], [-ouverture / 2, rc * 0.75]]);
}

// vue de côté : la fente de la vitre
module fente() difference() {
    union() {
        translate([-g, -100]) square([g, 100]);
        translate([-g - ep - 1, -100]) square([ep + 1.01, 100 - patte_ext]);      // patte extérieure plus courte
    }
    translate([-g, -patte_ext + 4]) circle(r = bosse);
    for (s = [0, 1]) translate([s ? 0 : -g, 0]) mirror([s, 0]) polygon([[-0.01, 0.01], [0.6, 0.01], [-0.01, -0.6]]);
}

module support() difference() {
    intersection() {
        union() {
            translate([0, 0, -patte_eau]) linear_extrude(haut - chanfrein) plan();
            for (i = [0 : 3]) translate([0, 0, pont - chanfrein]) linear_extrude(chanfrein * (i + 1) / 4) offset(delta = -chanfrein * i / 4) plan();
        }
        // bas des pattes arrondi, vu de face
        for (p = [[patte_eau, 50, 50 + g / 2], [patte_ext, -g / 2 + 0.01, 50]]) translate([0, p[1], 0]) rotate([90, 0, 0]) linear_extrude(p[2]) {
            translate([0, (pont - p[0]) / 2]) adouci(4) square([largeur, pont + p[0]], center = true);
            translate([-largeur / 2, -5]) square([largeur, 5 + pont]);
        }
    }
    en_x(largeur + 2) fente();
    // entrées du clip évasées en haut et en bas
    for (s = [0, 1]) translate([0, clip_y, s ? pont : -patte_eau]) mirror([0, 0, s]) translate([0, 0, -0.01]) cylinder(r1 = rc + 0.8, r2 = rc, h = 0.8);
}

if (piece == "support") translate([0, 0, pont]) rotate([180, 0, 0]) support();
else {
    color(noir) support();
    color("LightBlue", 0.35) translate([-30, -vitre - jeu_vitre / 2, -95]) cube([60, vitre, 95]);
    // tuyau : descend dans le clip, passe au-dessus de la vitre en boucle large
    color("WhiteSmoke") {
        translate([0, clip_y, -85]) cylinder(d = tuyau, h = 97);
        translate([0, clip_y - 30, 12]) rotate([90, 0, 90]) rotate_extrude(angle = 180) translate([30, 0]) circle(d = tuyau);
    }
}

// ---------------------------------------------------------------- vérifications
assert(ouverture < 2 * rc - 1, "ouverture du clip trop large : le tuyau ressort");
echo(encombrement = [largeur, g + ep + clip_y + sqrt(pow(rc + ep_clip, 2) - pow(ouverture / 2 + 1, 2)), haut]);
