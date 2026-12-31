// Petite boîte des soudures du flotteur de la réserve d'eau : boîte et pince d'un seul bloc, à cheval sur la vitre de
// 4 ou 5 mm (un STL pour chacune), avec un couvercle qui se clipse sur le côté.
//
// La boîte pend côté extérieur (au sec), la patte passe côté eau. Le fil du capteur entre par un tunnel au-dessus de la
// vitre et arrive dans la boîte ; le câble du Raspberry sort par-dessous (l'eau qui coulerait dessus s'éloigne).
//
// Version à coller (pince = false, capteur de trop-plein du refuge) : même boîte et même couvercle sans la patte, dos plat
// rainuré collé au silicone sur la paroi, fil du capteur par le dessus ou par le côté opposé au couvercle (fil_cote).
//
// Rendu des STL : make impression-3d → reserve/stl/
// piece = "boite" (imprimée sur le côté, ouverture en haut) | "couvercle" | "tout" (posée sur la vitre).
// Repère : x en largeur (couvercle en x+), y vers l'extérieur (vitre de y = -fente à 0), z = 0 sur le haut de la vitre.

piece = "tout";
pince = true;           // false = à coller, sans pince
fil_cote = false;       // à coller : true = fil du capteur par le côté opposé au couvercle, false = par le dessus
$fn = 64;
noir  = "#2A2A2A";
rouge = "#C81E1E";

/* [Vitre et câbles] */
vitre = 5;              // 4 ou 5
jeu_vitre = 0.3;
fil_capteur = 2;
cable_pi = 4;
jeu_fil = 0.4;          // sur le diamètre

/* [Boîte] */
cavite = [11, 9, 24];   // largeur, profondeur, hauteur libres pour les soudures
t = 1.6;                // parois
patte = [2.4, 14];      // côté eau : épaisseur, longueur
bosse = 0.5;            // serrage sur la vitre
r_ext = 3;
chanfrein = 0.6;
rainure = [1.2, 0.6];   // dos à coller : largeur, profondeur

/* [Couvercle] */
cv_ep = 1.6;
languette = [1.1, 3.4];  // épaisseur, hauteur des 2 languettes
jeu = 0.15;
clip = 0.45;            // saillie de l'ergot (0,3 de serrage par côté)

d_fil = fil_capteur + jeu_fil;
d_cable = cable_pi + jeu_fil;
fente = vitre + jeu_vitre;
fil_z = 1.2 + d_fil / 2;                // tunnel : 1,2 mm de matière au-dessus de la vitre
cav_haut = fil_z + d_fil / 2;
haut = cav_haut + t;
bas = cav_haut - cavite[2] - t;
prof = cavite[1] + 2 * t;
corps_l = cavite[0] + t;
trous_x = t + 4;                        // axe des 2 trous, sous les languettes du couvercle

module rr(p, s, r) { translate(p) offset(r = r) offset(delta = -r) square(s); }
// profil (y, z) extrudé suivant x
module en_x(h) { multmatrix([[0, 0, 1, 0], [1, 0, 0, 0], [0, 1, 0, 0]]) linear_extrude(h) children(); }
// extrusion suivant x avec le bord de x = 0 chanfreiné
module doux(h) {
    for (i = [0 : 3]) translate([i * chanfrein / 4, 0, 0]) en_x(h - i * chanfrein / 4)
        offset(delta = -chanfrein * (1 - (i + 1) / 4)) children();
}

module contour_boite() rr([0, bas], [prof, haut - bas], r_ext);
module profil() {
    contour_boite();
    intersection() {                                                    // pont au-dessus de la vitre
        rr([-fente - patte[0], bas], [fente + patte[0] + prof, haut - bas], r_ext);
        translate([-50, 0]) square([50 + r_ext, 50]);
    }
    translate([-fente - patte[0], 0]) hull() {                          // patte, bout arrondi
        translate([0, -1]) square([patte[0], 1.01]);
        translate([patte[0] / 2, -patte[1] + patte[0] / 2]) circle(d = patte[0]);
    }
    translate([-fente, -patte[1] + 3]) circle(r = bosse);
}
module cavite_2d(j = 0) rr([t + j, bas + t + j], [cavite[1] - 2 * j, cavite[2] - 2 * j], 1.5);

// trou horizontal à l'impression (haut = x+) : goutte tronquée, sans support ; axe suivant z, tourné ensuite
module goutte(d, l) linear_extrude(l) {
    circle(d = d);
    intersection() { rotate(-45) square(d / 2); translate([0, -d]) square([d / 2 * 1.15, 2 * d]); }
}

module ergots(s) for (c = [0, 1]) translate([corps_l - 2.2, c ? t + cavite[1] - s[0] : t + s[0], bas + t + cavite[2] / 2])
    rotate([0, 0, c ? 0 : 180]) translate([0, 0, -5]) linear_extrude(10)
        polygon([[-s[1], 0], [s[1], 0], [0, s[1]]]);

module boite() difference() {
    doux(corps_l) if (pince) profil(); else contour_boite();
    translate([t, 0, 0]) en_x(corps_l) cavite_2d();
    // tunnel du fil du capteur, au-dessus de la vitre, entrée évasée côté eau
    if (pince) {
        translate([trous_x, t + 1, fil_z]) rotate([90, 0, 0]) goutte(d_fil, 50);
        translate([trous_x, -fente - patte[0] - 0.01, fil_z]) rotate([-90, 0, 0]) cylinder(d1 = d_fil + 1.2, d2 = d_fil, h = 0.6);
    } else {
        // à coller : fil du capteur par le dessus ou par le côté, rainures du dos pour le silicone
        if (fil_cote) translate([0, t + cavite[1] / 2, cav_haut - 1.5 - d_fil / 2]) rotate([0, 90, 0]) {
            translate([0, 0, -1]) cylinder(d = d_fil, h = t + 2);
            translate([0, 0, -0.01]) cylinder(d1 = d_fil + 1, d2 = d_fil, h = 0.5);
        }
        else translate([trous_x, t + cavite[1] / 2, cav_haut - 1]) goutte(d_fil, t + 2);
        for (i = [-1.5 : 1 : 1.5]) translate([2, -0.01, (haut + bas) / 2 + i * 5 - rainure[0] / 2])
            cube([corps_l - 4, rainure[1], rainure[0]]);
    }
    // sortie du câble, sous la boîte
    translate([trous_x, t + cavite[1] / 2, bas - 1]) goutte(d_cable, t + 2);
    // creux des ergots du couvercle, encoche pour l'ouvrir à l'ongle
    ergots([0, clip + 0.15]);
    translate([corps_l, prof + 0.6, bas + t + cavite[2] / 2]) scale([0.9, 1.4, 5]) sphere(r = 1);
}

module couvercle() {
    translate([corps_l, 0, 0]) hull() {
        en_x(cv_ep - 0.8) contour_boite();
        en_x(cv_ep) offset(delta = -0.8) contour_boite();
    }
    // 2 languettes à ergot, le long des grands côtés
    difference() {
        translate([corps_l - languette[1], 0, 0]) en_x(languette[1] + 0.1) difference() {
            cavite_2d(jeu);
            translate([t + jeu + languette[0], bas]) square([cavite[1] - 2 * jeu - 2 * languette[0], haut - bas]);
        }
        // bouts des languettes dégagés : souples, et rien devant les câbles
        for (z = [bas, cav_haut - 4]) translate([0, 0, z]) cube([corps_l + 1, prof, z == bas ? t + 4 : 5]);
    }
    ergots([jeu, clip]);
}

if (piece == "boite") rotate([0, -90, 0]) boite();                       // ouverture vers le haut
else if (piece == "couvercle") rotate([0, 90, 0]) translate([-corps_l - cv_ep, 0, 0]) couvercle();
else if (piece == "collision") intersection() { boite(); translate([0.02, 0, 0]) couvercle(); }   // doit être vide
else if (piece == "ouvert") { color(noir) boite(); color(rouge) translate([14, 0, 0]) couvercle(); }
else {
    color(noir) boite();
    color(rouge) couvercle();
    color("LightBlue", 0.35) translate([-22, -vitre - jeu_vitre / 2, -45]) cube([60, vitre, 45]);
    color("WhiteSmoke") translate([trous_x, 0, fil_z]) rotate([90, 0, 0]) cylinder(d = fil_capteur, h = fente + patte[0] + 2);
    color("WhiteSmoke") translate([trous_x, -fente - patte[0] - 2, -40]) cylinder(d = fil_capteur, h = 40 + fil_z);
    color("DimGray") translate([trous_x, t + cavite[1] / 2, bas - 22]) cylinder(d = cable_pi, h = 24);
}

// ---------------------------------------------------------------- vérifications
assert(trous_x + d_cable / 2 * 1.15 <= corps_l - languette[1], "le câble touche les languettes du couvercle");
assert(d_cable + 2 <= cavite[1], "câble trop gros pour la boîte");
echo(encombrement = [corps_l + cv_ep, prof + fente + patte[0], haut - bas]);
