-- Historical cancelled tickets stay in Ticket, so seat occupancy must not be unique forever.
-- Run this once on an existing database; fresh installs already use the non-unique index in schema.sql.
ALTER TABLE Ticket
  DROP INDEX uq_showtime_seat,
  ADD INDEX idx_ticket_showtime_seat (ShowtimeID, SeatNumber);
