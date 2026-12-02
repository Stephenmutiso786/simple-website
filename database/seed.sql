USE returnpoint;

INSERT IGNORE INTO found_items (ref_no, title, category, public_description, private_details, location, found_date, status) VALUES
('RP-000024', 'Reusable water bottle', 'keys_other', 'A reusable bottle was handed in. Ask staff to verify its colour and distinguishing details.', NULL, 'Science block', '2026-12-02', 'open'),
('RP-000023', 'Scientific calculator', 'electronics', 'A scientific calculator was handed in. The model and identifying marks are kept private.', NULL, 'Library study area', '2026-11-30', 'open'),
('RP-000022', 'Small key set', 'keys_other', 'A small set of keys was handed in. Ask staff about a detail you recognize.', NULL, 'Cafeteria entrance', '2026-11-28', 'open'),
('RP-000021', 'Canvas tote bag', 'bags_clothing', 'A canvas tote bag was handed in. Its contents are not listed publicly.', NULL, 'Lecture hall 2', '2026-11-27', 'open'),
('RP-000020', 'Campus ID card', 'ids_documents', 'A campus ID card was handed in. The owner name and number are withheld.', NULL, 'Main courtyard', '2026-11-26', 'open'),
('RP-000019', 'Earbud case', 'electronics', 'An earbud case was handed in. The brand and pairing details are withheld.', NULL, 'Student centre', '2026-11-24', 'open');
