USE vinotinto_db;

-- Catálogo y mesas iniciales equivalentes a los valores predeterminados de la página.
INSERT IGNORE INTO Rol (nombre)
VALUES ('Administrador'), ('Mesero'), ('Chef');

INSERT IGNORE INTO Mesa (numero, capacidad)
VALUES
    (1, 2), (2, 3), (3, 4), (4, 5), (5, 6),
    (6, 7), (7, 8), (8, 9), (9, 10), (10, 12);

INSERT IGNORE INTO Producto (id_producto, categoria, nombre, descripcion, precio)
VALUES
    ('arepa-choclo', 'Entradas', 'Arepitas de choclo', 'Arepitas doradas con queso campesino y hogao de la casa.', 18000),
    ('empanadas-vinotinto', 'Entradas', 'Empanaditas Vinotinto', 'Masa crujiente, carne de res y ají artesanal.', 22000),
    ('patacones-camarones', 'Entradas', 'Patacones con camarones', 'Patacón crocante, camarones al ajillo y toque de limón.', 32000),
    ('ajiaco-santafereño', 'Platos fuertes', 'Ajiaco santafereño', 'Tres papas, pollo, mazorca, guascas y acompañamientos.', 38000),
    ('sobrebarriga', 'Platos fuertes', 'Sobrebarriga criolla', 'Sobrebarriga tierna en salsa criolla, papa y arroz.', 46000),
    ('trucha-almendras', 'Platos fuertes', 'Trucha a las almendras', 'Trucha fresca, almendras tostadas y vegetales de temporada.', 52000),
    ('lomo-vino-tinto', 'Platos fuertes', 'Lomo al vino tinto', 'Lomo de res a la parrilla con reducción de vino y puré.', 58000),
    ('limonada-coco', 'Bebidas', 'Limonada de coco', 'Limón fresco y coco cremoso, servida bien fría.', 14000),
    ('jugo-lulo', 'Bebidas', 'Jugo natural de lulo', 'Lulo colombiano preparado en agua o en leche.', 11000),
    ('agua-gas', 'Bebidas', 'Agua con gas', 'Agua mineral con gas, botella individual.', 8000),
    ('tres-leches', 'Postres', 'Torta tres leches', 'Bizcocho esponjoso, crema suave y canela.', 16000),
    ('merengon-frutas', 'Postres', 'Merengón de frutas', 'Merengue artesanal con crema y frutas frescas.', 19000);

-- Los usuarios los debe crear el backend con hashes de contraseña seguros.
