# Impression 3D

Toutes les pièces à imprimer de l'installation. Chaque dossier a la même organisation :

```
<dossier>/
  README.md        pièces, impression, montage, réglages
  *.scad           sources paramétrables (OpenSCAD)
  apercu*.png      aperçus de l'ensemble monté (preview-*.png pour le filtre à rouleau)
  stl/             STL à imprimer, numérotés dans l'ordre de montage, couleur dans le nom (noir / rouge),
                   + assemblage.stl / .3mf : ensemble monté à visualiser, pas à imprimer
  svg/             formes importées par les sources (poisson-clown, décor), si besoin
```

| Dossier | Contenu |
|---|---|
| [`boitier-myreefpi/`](boitier-myreefpi/README.md) | boîtier des 16 connecteurs GX-12 avec le Raspberry Pi 4, le convertisseur 5 V et un ventilateur dedans |
| [`boitier-myreefpi-v2/`](boitier-myreefpi-v2/README.md) | **version compacte** du boîtier (150 × 80 × 102, ≈ 1,2 L au lieu de 2,9) : 17 GX-12 dans le fond imprimé (numéros seuls), entrée 12 V sur le flanc, module relais puis platine du Pi en couches, ventilateur sur le couvercle arrière, sans carte en T |
| [`roller-filter-triangle/`](roller-filter-triangle/README.md) | filtre à rouleau 113 mm replié en triangle pour la décante 23 × 32 cm (noms de fichiers en anglais) |
| [`feeder/`](feeder/README.md) | nourrisseur automatique à disque doseur, hors de l'aquarium |
| [`osmolateur/`](osmolateur/README.md) | support réglable des 2 flotteurs de l'osmolateur, sur la vitre de la décante, et pince du tuyau d'arrivée d'eau |
| [`sondes-temperature/`](sondes-temperature/README.md) | supports des sondes DS18B20 : eau (décante) et air (vitre du fond) |
| [`reserve/`](reserve/README.md) | équerre pour le flotteur de la réserve d'eau osmosée, collée au silicone, et petite boîte des soudures à cheval sur la vitre de 4 ou 5 mm (ou à coller, pour le capteur du refuge) |
| [`ecumeur/`](ecumeur/README.md) | petit boîtier du capteur de l'écumeur, collé à plat au silicone : câble de 3 mm par un côté, embase GX-12 sur le couvercle clipsé ; version refuge collée contre la paroi |
| [`refuge/`](refuge/README.md) | couvercle du refuge : corps et 4 pieds d'angle vissés, éclairage LED sous un plexi tenu par un cadre vissé, ventilateur 60 × 60 sous un capot-grille, boîtier de soudure à embase GX-12, décor gravé |

Règles communes :

- plateau de **180 × 180 × 180 mm** : chaque pièce y tient ;
- filaments **noir** et **rouge**, couleur indiquée dans le nom de chaque STL ;
- impression **sans support** (surplombs à 45° au plus, gravures en creux) ;
- pas de vis métalliques sur les pièces de la décante et de l'aquarium (pièces clipsées, goupilles imprimées ou collage).

Régénérer tous les STL (OpenSCAD dans Docker, rien à installer) :

```bash
make impression-3d
```
