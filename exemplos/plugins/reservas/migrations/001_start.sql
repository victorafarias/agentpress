CREATE TABLE {bookings} (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  room_id CHAR(26) NOT NULL,
  arrive DATE NOT NULL,
  depart DATE NOT NULL,
  guests INT UNSIGNED NOT NULL,
  name VARCHAR(80) NOT NULL,
  email VARCHAR(190) NOT NULL,
  phone VARCHAR(30) NOT NULL,
  message VARCHAR(1000) NOT NULL DEFAULT '',
  status VARCHAR(12) NOT NULL DEFAULT 'pendente',
  token CHAR(48) NOT NULL,
  created_at DATETIME NOT NULL,
  KEY room (room_id, arrive, depart)
);
