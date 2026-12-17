CREATE OR REPLACE VIEW VW_COMENZI_TOTAL AS
SELECT
    c.id_comanda,
    c.id_client,
    CONCAT(cl.nume, ' ', cl.prenume) AS client,
    c.data_comanda,
    c.status,
    c.metoda_plata,
    COALESCE(SUM(d.cantitate * d.pret_unitar * (1 - d.discount / 100)), 0) AS total
FROM COMENZI c
JOIN CLIENTI cl ON cl.id_client = c.id_client
LEFT JOIN DETALII_COMANDA d ON d.id_comanda = c.id_comanda
GROUP BY c.id_comanda;

CREATE OR REPLACE VIEW VW_CLIENT_COMENZI AS
SELECT
    u.username,
    c.id_comanda,
    c.data_comanda,
    c.metoda_plata,
    c.status,
    COALESCE(SUM(d.cantitate * d.pret_unitar * (1 - d.discount / 100)), 0) AS total,
    GROUP_CONCAT(CONCAT(p.nume_produs, ' (x', d.cantitate, ')') SEPARATOR ', ') AS produse
FROM COMENZI c
JOIN CLIENTI cl ON cl.id_client = c.id_client
JOIN UTILIZATORI u ON u.id_utilizator = cl.id_utilizator
LEFT JOIN DETALII_COMANDA d ON d.id_comanda = c.id_comanda
LEFT JOIN PRODUSE p ON p.id_produs = d.id_produs
GROUP BY c.id_comanda;

CREATE OR REPLACE VIEW VW_PRODUSE_RECOMANDATE AS
SELECT
    p.id_produs,
    p.nume_produs,
    cat.nume_categorie,
    p.pret,
    p.stoc,
    p.garantie_luni,
    ROUND(AVG(r.rating), 1) AS nota
FROM PRODUSE p
JOIN CATEGORII cat ON cat.id_categorie = p.id_categorie
LEFT JOIN RECENZII r ON r.id_produs = p.id_produs
WHERE p.stoc > 0
GROUP BY p.id_produs;
