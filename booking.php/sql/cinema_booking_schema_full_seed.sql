CREATE DATABASE IF NOT EXISTS cinema_booking CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE cinema_booking;

-- =========================================================
-- FRESH INSTALL / RESET SCRIPT
-- WARNING: This script drops existing tables and deletes data.
-- Run only when you intend to rebuild the database from zero.
-- =========================================================

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS FoodOrderDetail;
DROP TABLE IF EXISTS Ticket;
DROP TABLE IF EXISTS SeatHold;
DROP TABLE IF EXISTS OrderPromo;
DROP TABLE IF EXISTS CinemaFood;
DROP TABLE IF EXISTS Seat;
DROP TABLE IF EXISTS `Order`;
DROP TABLE IF EXISTS Promotion;
DROP TABLE IF EXISTS Redemption;
DROP TABLE IF EXISTS Reward;
DROP TABLE IF EXISTS Showtime;
DROP TABLE IF EXISTS Food;
DROP TABLE IF EXISTS Movie;
DROP TABLE IF EXISTS Hall;
DROP TABLE IF EXISTS Cinema;
DROP TABLE IF EXISTS User;
DROP TABLE IF EXISTS UserTier;

SET FOREIGN_KEY_CHECKS = 1;

-- =========================================================
-- 1. USER / MEMBERSHIP TABLES
-- =========================================================

CREATE TABLE UserTier (
  TierID INT(11) NOT NULL AUTO_INCREMENT,
  TierName VARCHAR(20) NOT NULL,
  GetPointRate DECIMAL(4,2) NOT NULL DEFAULT 1.00,
  RequiredPoints INT(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (TierID),
  UNIQUE KEY uq_tier_name (TierName)
) ENGINE=InnoDB;

CREATE TABLE User (
  UserID INT(11) NOT NULL AUTO_INCREMENT,
  UserName VARCHAR(30) NOT NULL,
  UserEmail VARCHAR(50) NOT NULL,
  UserPassword VARCHAR(255) NOT NULL,
  UserPhone VARCHAR(20) DEFAULT NULL,
  UserGender VARCHAR(10) DEFAULT NULL,
  PointsBalance INT(11) NOT NULL DEFAULT 0,
  TotalPoints INT(11) NOT NULL DEFAULT 0,
  TierID INT(11) NOT NULL DEFAULT 1,
  UserRole INT(11) NOT NULL DEFAULT 1,
  MembershipStatus VARCHAR(20) NOT NULL DEFAULT 'Active',
  CreatedAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (UserID),
  UNIQUE KEY uq_user_email (UserEmail),
  KEY idx_user_tier (TierID),
  CONSTRAINT fk_user_tier FOREIGN KEY (TierID) REFERENCES UserTier(TierID)
) ENGINE=InnoDB;

-- =========================================================
-- 2. CINEMA / HALL / SEAT TABLES
-- =========================================================

CREATE TABLE Cinema (
  CinemaID INT(11) NOT NULL AUTO_INCREMENT,
  CinemaName VARCHAR(100) NOT NULL,
  Location VARCHAR(100) NOT NULL,
  PRIMARY KEY (CinemaID)
) ENGINE=InnoDB;

CREATE TABLE Hall (
  HallID INT(11) NOT NULL AUTO_INCREMENT,
  HallType VARCHAR(20) NOT NULL,
  Capacity INT(11) NOT NULL,
  CinemaID INT(11) NOT NULL,
  RowsCount INT(11) NOT NULL DEFAULT 8,
  SeatsPerRow INT(11) NOT NULL DEFAULT 10,
  PRIMARY KEY (HallID),
  KEY idx_hall_cinema (CinemaID),
  CONSTRAINT fk_hall_cinema FOREIGN KEY (CinemaID) REFERENCES Cinema(CinemaID)
) ENGINE=InnoDB;

-- Seat is a seat-layout master table.
-- The existing booking pages may still generate the layout from
-- Hall.RowsCount and Hall.SeatsPerRow unless the PHP code queries Seat.
CREATE TABLE Seat (
  SeatID INT(11) NOT NULL AUTO_INCREMENT,
  HallID INT(11) NOT NULL,
  SeatNumber VARCHAR(5) NOT NULL,
  SeatRow CHAR(1) NOT NULL,
  SeatColumn INT(11) NOT NULL,
  SeatType VARCHAR(20) NOT NULL DEFAULT 'Standard',
  PRIMARY KEY (SeatID),
  UNIQUE KEY uq_seat_hall_number (HallID, SeatNumber),
  KEY idx_seat_hall (HallID),
  CONSTRAINT fk_seat_hall FOREIGN KEY (HallID) REFERENCES Hall(HallID) ON DELETE CASCADE
) ENGINE=InnoDB;

-- =========================================================
-- 3. MOVIE / SHOWTIME TABLES
-- =========================================================

CREATE TABLE Movie (
  MovieID INT(11) NOT NULL AUTO_INCREMENT,
  MovieName VARCHAR(100) NOT NULL,
  MovieType VARCHAR(20) NOT NULL,
  MovieDuration INT(11) NOT NULL,
  MovieLanguage VARCHAR(30) NOT NULL DEFAULT 'English',
  Rating VARCHAR(10) NOT NULL DEFAULT 'PG13',
  ReleaseDate DATE DEFAULT NULL,
  Description TEXT NOT NULL,
  PosterUrl VARCHAR(255) DEFAULT NULL,
  TrailerUrl VARCHAR(500) DEFAULT NULL,
  Status VARCHAR(20) NOT NULL DEFAULT 'Now Showing',
  PRIMARY KEY (MovieID)
) ENGINE=InnoDB;

CREATE TABLE Showtime (
  ShowtimeID INT(11) NOT NULL AUTO_INCREMENT,
  MovieID INT(11) NOT NULL,
  HallID INT(11) NOT NULL,
  ShowDate DATE NOT NULL,
  StartTime TIME NOT NULL,
  BasePrice DECIMAL(10,2) NOT NULL,
  PRIMARY KEY (ShowtimeID),
  KEY idx_showtime_movie_date (MovieID, ShowDate),
  KEY idx_showtime_hall_date (HallID, ShowDate),
  CONSTRAINT fk_showtime_movie FOREIGN KEY (MovieID) REFERENCES Movie(MovieID) ON DELETE CASCADE,
  CONSTRAINT fk_showtime_hall FOREIGN KEY (HallID) REFERENCES Hall(HallID)
) ENGINE=InnoDB;

-- =========================================================
-- 4. FOOD / CINEMA-SPECIFIC INVENTORY TABLES
-- =========================================================

CREATE TABLE Food (
  FoodID INT(11) NOT NULL AUTO_INCREMENT,
  FoodCode VARCHAR(10) DEFAULT NULL,
  FoodName VARCHAR(80) NOT NULL,
  FoodType VARCHAR(20) NOT NULL,
  FoodQty INT(11) NOT NULL DEFAULT 0,
  FoodPrice DECIMAL(10,2) NOT NULL,
  PointsRequired INT(11) NOT NULL DEFAULT 0,
  ExpiryDate DATE DEFAULT NULL,
  PRIMARY KEY (FoodID),
  UNIQUE KEY uq_food_code (FoodCode)
) ENGINE=InnoDB;

-- Each cinema has its own stock for each food product.
CREATE TABLE CinemaFood (
  CinemaID INT(11) NOT NULL,
  FoodID INT(11) NOT NULL,
  FoodQty INT(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (CinemaID, FoodID),
  KEY idx_cinemafood_food (FoodID),
  CONSTRAINT fk_cinemafood_cinema FOREIGN KEY (CinemaID) REFERENCES Cinema(CinemaID) ON DELETE CASCADE,
  CONSTRAINT fk_cinemafood_food FOREIGN KEY (FoodID) REFERENCES Food(FoodID) ON DELETE CASCADE
) ENGINE=InnoDB;

-- =========================================================
-- 5. PROMOTION / REWARD TABLES
-- =========================================================

CREATE TABLE Reward (
  RewardID INT(11) NOT NULL AUTO_INCREMENT,
  RewardName VARCHAR(50) NOT NULL,
  RewardType VARCHAR(20) NOT NULL,
  PointsRequired INT(11) NOT NULL,
  Stock INT(11) NOT NULL DEFAULT 0,
  VoucherAmount DECIMAL(10,2) DEFAULT NULL,
  VoucherScope VARCHAR(20) NOT NULL DEFAULT 'all',
  PRIMARY KEY (RewardID)
) ENGINE=InnoDB;

CREATE TABLE Redemption (
  RedemptionID INT(11) NOT NULL AUTO_INCREMENT,
  UserID INT(11) NOT NULL,
  RewardID INT(11) NOT NULL,
  PointsDeducted INT(11) NOT NULL,
  RedeemDate DATE NOT NULL,
  Status VARCHAR(20) NOT NULL DEFAULT 'Available',
  PRIMARY KEY (RedemptionID),
  KEY idx_redemption_user (UserID),
  KEY idx_redemption_reward (RewardID),
  CONSTRAINT fk_redemption_user FOREIGN KEY (UserID) REFERENCES User(UserID),
  CONSTRAINT fk_redemption_reward FOREIGN KEY (RewardID) REFERENCES Reward(RewardID)
) ENGINE=InnoDB;

CREATE TABLE Promotion (
  PromoID INT(11) NOT NULL AUTO_INCREMENT,
  PromoCode VARCHAR(30) NOT NULL,
  PromoName VARCHAR(80) NOT NULL,
  DiscountType VARCHAR(20) NOT NULL DEFAULT 'percent',
  DiscountValue DECIMAL(10,2) NOT NULL,
  ValidFrom DATE NOT NULL,
  ValidTo DATE NOT NULL,
  Status VARCHAR(20) NOT NULL DEFAULT 'Active',
  PRIMARY KEY (PromoID),
  UNIQUE KEY uq_promo_code (PromoCode)
) ENGINE=InnoDB;

-- =========================================================
-- 6. ORDER / TICKET / HOLD / FOOD ORDER TABLES
-- =========================================================

CREATE TABLE `Order` (
  OrderID INT(11) NOT NULL AUTO_INCREMENT,
  UserID INT(11) NOT NULL,
  CinemaID INT(11) DEFAULT NULL,
  PointsUsed INT(11) NOT NULL DEFAULT 0,
  PointsEarned INT(11) NOT NULL DEFAULT 0,
  OrderDateTime DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PaymentMethod VARCHAR(20) DEFAULT NULL,
  PaymentStatus VARCHAR(20) NOT NULL DEFAULT 'Pending',
  PromoID INT(11) DEFAULT NULL,
  DiscountAmount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  TotalAmount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (OrderID),
  KEY idx_order_cinema (CinemaID),
  KEY idx_order_user (UserID),
  CONSTRAINT fk_order_user FOREIGN KEY (UserID) REFERENCES User(UserID),
  CONSTRAINT fk_order_promo FOREIGN KEY (PromoID) REFERENCES Promotion(PromoID),
  CONSTRAINT fk_order_cinema FOREIGN KEY (CinemaID) REFERENCES Cinema(CinemaID) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE Ticket (
  TicketID INT(11) NOT NULL AUTO_INCREMENT,
  SeatNumber VARCHAR(5) NOT NULL,
  TicketType VARCHAR(10) NOT NULL,
  OrderID INT(11) NOT NULL,
  ShowtimeID INT(11) NOT NULL,
  TicketPrice DECIMAL(10,2) NOT NULL,
  PRIMARY KEY (TicketID),
  KEY idx_ticket_showtime_seat (ShowtimeID, SeatNumber),
  KEY idx_ticket_order (OrderID),
  CONSTRAINT fk_ticket_order FOREIGN KEY (OrderID) REFERENCES `Order`(OrderID) ON DELETE CASCADE,
  CONSTRAINT fk_ticket_showtime FOREIGN KEY (ShowtimeID) REFERENCES Showtime(ShowtimeID)
) ENGINE=InnoDB;

CREATE TABLE SeatHold (
  HoldID INT(11) NOT NULL AUTO_INCREMENT,
  ShowtimeID INT(11) NOT NULL,
  SeatNumber VARCHAR(5) NOT NULL,
  UserID INT(11) NOT NULL,
  ExpiresAt DATETIME NOT NULL,
  PRIMARY KEY (HoldID),
  UNIQUE KEY uq_hold_seat (ShowtimeID, SeatNumber),
  CONSTRAINT fk_hold_showtime FOREIGN KEY (ShowtimeID) REFERENCES Showtime(ShowtimeID) ON DELETE CASCADE,
  CONSTRAINT fk_hold_user FOREIGN KEY (UserID) REFERENCES User(UserID) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE FoodOrderDetail (
  FoodOrderID INT(11) NOT NULL AUTO_INCREMENT,
  OrderID INT(11) NOT NULL,
  FoodID INT(11) NOT NULL,
  FoodStock INT(11) NOT NULL,
  PointsPaid INT(11) NOT NULL DEFAULT 0,
  SubTotal DECIMAL(10,2) NOT NULL,
  PRIMARY KEY (FoodOrderID),
  KEY idx_fod_order (OrderID),
  KEY idx_fod_food (FoodID),
  CONSTRAINT fk_fod_order FOREIGN KEY (OrderID) REFERENCES `Order`(OrderID) ON DELETE CASCADE,
  CONSTRAINT fk_fod_food FOREIGN KEY (FoodID) REFERENCES Food(FoodID)
) ENGINE=InnoDB;

-- =========================================================
-- 7. SEED DATA: MEMBERSHIP TIERS
-- =========================================================

INSERT INTO UserTier (TierName, GetPointRate, RequiredPoints) VALUES
('Silver', 1.00, 0),
('Gold', 1.25, 500),
('Platinum', 1.50, 1500);

-- Demo login accounts for a fresh installation.
-- For demonstration only, all accounts use the same PHP password_hash value.
-- Password for every account below: Admin@123
INSERT INTO User
(UserName, UserEmail, UserPassword, UserPhone, UserGender, PointsBalance, TotalPoints, TierID, UserRole, MembershipStatus)
VALUES
('Admin', 'admin@cinema.com', '$2y$10$FyBkN3HTq7qxxMbQtHJnKOvGuGTDEIhAtA1NQFmuraPupH5A9YOMO', NULL, NULL, 0, 0, 1, 0, 'Active'),
('Sarah Tan', 'sarah.tan@example.com', '$2y$10$FyBkN3HTq7qxxMbQtHJnKOvGuGTDEIhAtA1NQFmuraPupH5A9YOMO', '0123456781', 'Female', 320, 520, 2, 1, 'Active'),
('Daniel Lim', 'daniel.lim@example.com', '$2y$10$FyBkN3HTq7qxxMbQtHJnKOvGuGTDEIhAtA1NQFmuraPupH5A9YOMO', '0123456782', 'Male', 650, 1200, 2, 1, 'Active'),
('Aisha Rahman', 'aisha.rahman@example.com', '$2y$10$FyBkN3HTq7qxxMbQtHJnKOvGuGTDEIhAtA1NQFmuraPupH5A9YOMO', '0123456783', 'Female', 180, 300, 1, 1, 'Active'),
('Jason Wong', 'jason.wong@example.com', '$2y$10$FyBkN3HTq7qxxMbQtHJnKOvGuGTDEIhAtA1NQFmuraPupH5A9YOMO', '0123456784', 'Male', 1500, 2000, 3, 1, 'Active'),
('Mei Chen', 'mei.chen@example.com', '$2y$10$FyBkN3HTq7qxxMbQtHJnKOvGuGTDEIhAtA1NQFmuraPupH5A9YOMO', '0123456785', 'Female', 75, 175, 1, 1, 'Active');

-- =========================================================
-- 8. SEED DATA: 8 CINEMA LOCATIONS
-- =========================================================

INSERT INTO Cinema (CinemaName, Location) VALUES
('Starlight Cinema', 'KLCC'),
('Starlight Cinema', 'LaLaport'),
('Starlight Cinema', '1 Utama'),
('Starlight Cinema', 'Pavilion Bukit Bintang'),
('Starlight Cinema', 'Mid Valley'),
('Starlight Cinema', 'Sunway Putra'),
('Starlight Cinema', 'Sunway Velocity'),
('Starlight Cinema', 'Sunway Pyramid');

-- =========================================================
-- 9. SEED DATA: 44 HALLS
-- Each hall has 8 rows x 10 seats = 80 seats.
-- Total: 44 halls x 80 seats = 3,520 seats.
-- =========================================================

INSERT INTO Hall (HallType, Capacity, CinemaID, RowsCount, SeatsPerRow) VALUES
('Deluxe', 80, 1, 8, 10),
('Indulge', 80, 1, 8, 10),
('Imax', 80, 1, 8, 10),
('Big Screen', 80, 1, 8, 10),
('Dolby Cinema', 80, 1, 8, 10),
('Deluxe', 80, 2, 8, 10),
('Indulge', 80, 2, 8, 10),
('Imax', 80, 2, 8, 10),
('Big Screen', 80, 2, 8, 10),
('4DX', 80, 2, 8, 10),
('Deluxe', 80, 3, 8, 10),
('Indulge', 80, 3, 8, 10),
('Imax', 80, 3, 8, 10),
('Big Screen', 80, 3, 8, 10),
('4DX', 80, 3, 8, 10),
('ScreenX', 80, 3, 8, 10),
('Dolby Cinema', 80, 3, 8, 10),
('Deluxe', 80, 4, 8, 10),
('Imax', 80, 4, 8, 10),
('Big Screen', 80, 4, 8, 10),
('4DX', 80, 4, 8, 10),
('Dolby Cinema', 80, 4, 8, 10),
('Deluxe', 80, 5, 8, 10),
('Indulge', 80, 5, 8, 10),
('Big Screen', 80, 5, 8, 10),
('ScreenX', 80, 5, 8, 10),
('Dolby Cinema', 80, 5, 8, 10),
('Deluxe', 80, 6, 8, 10),
('Indulge', 80, 6, 8, 10),
('Imax', 80, 6, 8, 10),
('Big Screen', 80, 6, 8, 10),
('Deluxe', 80, 7, 8, 10),
('Indulge', 80, 7, 8, 10),
('Imax', 80, 7, 8, 10),
('Big Screen', 80, 7, 8, 10),
('ScreenX', 80, 7, 8, 10),
('Dolby Cinema', 80, 7, 8, 10),
('Deluxe', 80, 8, 8, 10),
('Indulge', 80, 8, 8, 10),
('Imax', 80, 8, 8, 10),
('Big Screen', 80, 8, 8, 10),
('4DX', 80, 8, 8, 10),
('ScreenX', 80, 8, 8, 10),
('Dolby Cinema', 80, 8, 8, 10);

-- Generate all 80 seat records for every hall.
-- Seat numbers: A1-A10, B1-B10, ... H1-H10.
INSERT INTO Seat (HallID, SeatNumber, SeatRow, SeatColumn, SeatType)
SELECT
  h.HallID,
  CONCAT(CHAR(65 + r.RowNo), c.ColNo),
  CHAR(65 + r.RowNo),
  c.ColNo,
  CASE WHEN r.RowNo IN (0, 7) THEN 'Standard' ELSE 'Standard' END
FROM Hall h
CROSS JOIN (
  SELECT 0 AS RowNo UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3
  UNION ALL SELECT 4 UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7
) r
CROSS JOIN (
  SELECT 1 AS ColNo UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4
  UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8
  UNION ALL SELECT 9 UNION ALL SELECT 10
) c
WHERE r.RowNo < h.RowsCount
  AND c.ColNo <= h.SeatsPerRow;

-- =========================================================
-- 10. SEED DATA: MOVIES
-- Original 8 movie records are retained.
-- =========================================================

INSERT INTO Movie
(MovieName, MovieType, MovieDuration, MovieLanguage, Rating, ReleaseDate, Description, PosterUrl, TrailerUrl, Status)
VALUES
('Godzilla x Kong: Supernova', 'Fantasy', 138, 'English', 'PG13', '2027-03-26',
 'When crystalline meteors crash to Earth, rookie Monarch employee Jesse Portman realizes they signal a much larger cosmic crisis. She tries to rally Monarch, including Titan veterinarian Trapper, to team up with Godzilla and Kong before the situation spirals into a global cataclysm.',
 '/cinema_Booking/booking.php/assets/images/posters/godzilla-x-kong-supernova-poster.webp',
 'https://youtu.be/7-H5jiGZeTM', 'Coming Soon'),

('Avengers: Doomsday', 'Action', 150, 'English', 'PG13', '2026-12-17',
 'The Avengers return in an epic showdown that unites Earths mightiest heroes with the Fantastic Four, the X-Men, the Thunderbolts, and Wakanda. Their greatest threat emerges when Doctor Doom sets his sights on harnessing the reality-altering powers of Franklin Richards.',
 '/cinema_Booking/booking.php/assets/images/posters/Avengers-doomsday-poster.webp',
 'https://youtu.be/Wb8Tq_HD4E8', 'Now Showing'),

('The Odyssey', 'Fantasy', 172, 'English', 'PG13', '2026-07-17',
 'Following the Trojan War, Odysseus, king of Ithaca, faces a perilous voyage home filled with mythical creatures and trials that test his cunning and humanity.',
 '/cinema_Booking/booking.php/assets/images/posters/The-odyssey-poster.jpg',
 'https://youtu.be/Mzw2ttJD2qQ', 'Now Showing'),

('GODZILLA MINUS ZERO', 'Fantasy', 135, 'Japanese', 'PG13', '2026-11-05',
 'Set in 1949, the Shikishima family confronts a fresh catastrophe two years after surviving their previous ordeal with the legendary monster.',
 '/cinema_Booking/booking.php/assets/images/posters/godzilla-minus-zero-poster.jpeg',
 'https://youtu.be/pWJjYoqVSjQ', 'Now Showing'),

('The Nine Emperor 乩身之九皇大帝', 'Drama', 115, 'Mandarin', 'PG13', '2026-11-26',
 'During the Nine Emperor Gods Festival, a mysterious spirit possession reveals a hidden death and a terrifying conspiracy. A devoted temple master and his son must work together to uncover the truth.',
 '/cinema_Booking/booking.php/assets/images/posters/The-Nine-Emperor-Poster.jpg',
 'https://youtu.be/bczWfk6tBSc', 'Now Showing'),

('SPIDER-MAN: BRAND NEW DAY', 'Fantasy', 152, 'English', 'PG13', '2026-07-31',
 'Set four years after Spider-Man: No Way Home, Peter Parker operates as a full-time Spider-Man in a world that has forgotten who he is. He faces new threats while dealing with an unexpected physical transformation.',
 '/cinema_Booking/booking.php/assets/images/posters/Spider-man-Brand-New-Day-Poster.jpg',
 'https://youtu.be/daXaTug8rL4', 'Now Showing'),

('CHAINSAW MAN – THE MOVIE: REZE ARC', 'Horror', 101, 'Japanese', '18', '2025-09-19',
 'Denji dreams of living a simple life. A rainy afternoon encounter with Reze, a mysterious girl working at a small cafe, offers him a glimpse of an ordinary life beyond bloodshed and chaos.',
 '/cinema_Booking/booking.php/assets/images/posters/Chainsaw-Man-The-Movie-Reze-Arc-Poster.webp',
 'https://youtu.be/YfJoHSSTvEI', 'Now Showing'),

('Spider-Man: Beyond the Spider-Verse', 'Action', 137, 'English', 'PG13', '2027-02-14',
 'Miles Morales is hunted across dimensions by the Spider-Man League. Trapped on Earth-42, Miles must find a way home and fight his fate while Gwen Stacy leads a reunited Spider-Man team to his rescue.',
 '/cinema_Booking/booking.php/assets/images/posters/Spider-man-Beyond-The-Spider-Verse-Poster.jpg',
 'https://youtu.be/mhqmZsCiAEA', 'Coming Soon'),

('Dune: Part Two', 'Sci-Fi', 166, 'English', 'PG13', '2024-02-29',
 'Paul Atreides unites with Chani and the Fremen while seeking revenge against the conspirators who destroyed his family.',
 NULL, NULL, 'Now Showing'),

('Inside Out 2', 'Animation', 96, 'English', 'PG', '2024-06-13',
 'Riley enters her teenage years as new emotions arrive and challenge the balance inside her mind.',
 NULL, NULL, 'Now Showing'),

('Kung Fu Panda 4', 'Animation', 94, 'English', 'PG', '2024-03-08',
 'Po searches for a successor while facing a new villain capable of changing appearances.',
 NULL, NULL, 'Now Showing'),

('Deadpool & Wolverine', 'Action', 128, 'English', '18', '2024-07-25',
 'Wade Wilson is pulled into a new mission and joins forces with Wolverine to face a dangerous threat.',
 NULL, NULL, 'Now Showing');

-- =========================================================
-- 11. SEED DATA: MANY SHOWTIMES
-- Creates 4 sessions per day for the next 7 days for each
-- currently-showing movie in a group of halls.
-- Times: 10:00, 13:30, 17:00, 20:30.
-- This creates hundreds of future showtimes automatically.
-- =========================================================

INSERT INTO Showtime (MovieID, HallID, ShowDate, StartTime, BasePrice)
SELECT
  m.MovieID,
  h.HallID,
  DATE_ADD(CURDATE(), INTERVAL d.DayOffset DAY),
  t.StartTime,
  CASE
    WHEN h.HallType IN ('Imax', 'Dolby Cinema', '4DX', 'ScreenX') THEN 42.00
    WHEN h.HallType = 'Indulge' THEN 36.00
    WHEN h.HallType = 'Big Screen' THEN 32.00
    ELSE 26.00
  END
FROM Movie m
JOIN Hall h
  ON MOD(h.HallID, 8) = MOD(m.MovieID, 8)
CROSS JOIN (
  SELECT 1 AS DayOffset UNION ALL SELECT 2 UNION ALL SELECT 3
  UNION ALL SELECT 4 UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7
) d
CROSS JOIN (
  SELECT '10:00:00' AS StartTime
  UNION ALL SELECT '13:30:00'
  UNION ALL SELECT '17:00:00'
  UNION ALL SELECT '20:30:00'
) t
WHERE m.Status = 'Now Showing';

-- =========================================================
-- 12. SEED DATA: FOOD MENU
-- FoodQty is retained for compatibility with older pages.
-- Actual cinema-specific stock is stored in CinemaFood.
-- =========================================================

INSERT INTO Food
(FoodCode, FoodName, FoodType, FoodQty, FoodPrice, PointsRequired, ExpiryDate)
VALUES
('F101', 'Popcorn', 'Snacks', 120, 12.00, 20, DATE_ADD(CURDATE(), INTERVAL 180 DAY)),
('F102', 'Nachos', 'Snacks', 80, 14.00, 25, DATE_ADD(CURDATE(), INTERVAL 180 DAY)),
('F103', 'Cheese Pizza', 'Main Course', 45, 18.00, 32, DATE_ADD(CURDATE(), INTERVAL 180 DAY)),
('F104', 'Chicken Burger', 'Main Course', 30, 16.00, 0, DATE_ADD(CURDATE(), INTERVAL 180 DAY)),
('F105', 'Coca Cola', 'Beverages', 200, 6.00, 12, DATE_ADD(CURDATE(), INTERVAL 180 DAY)),
('F106', 'Bottled Water', 'Beverages', 150, 4.00, 0, DATE_ADD(CURDATE(), INTERVAL 365 DAY)),
('F107', 'Hot Dog', 'Main Course', 60, 13.00, 20, DATE_ADD(CURDATE(), INTERVAL 120 DAY)),
('F108', 'French Fries', 'Snacks', 90, 10.00, 15, DATE_ADD(CURDATE(), INTERVAL 120 DAY)),
('F109', 'Caramel Popcorn', 'Snacks', 100, 15.00, 25, DATE_ADD(CURDATE(), INTERVAL 180 DAY)),
('F110', 'Mineral Water', 'Beverages', 180, 3.50, 0, DATE_ADD(CURDATE(), INTERVAL 365 DAY)),
('F111', 'Iced Lemon Tea', 'Beverages', 100, 7.00, 12, DATE_ADD(CURDATE(), INTERVAL 180 DAY)),
('F112', 'Combo Set A', 'Combo', 50, 25.00, 40, DATE_ADD(CURDATE(), INTERVAL 120 DAY)),
('F113', 'Combo Set B', 'Combo', 50, 32.00, 50, DATE_ADD(CURDATE(), INTERVAL 120 DAY)),
('F114', 'Chocolate Brownie', 'Dessert', 40, 9.00, 15, DATE_ADD(CURDATE(), INTERVAL 90 DAY)),
('F115', 'Chicken Nuggets', 'Snacks', 70, 12.00, 20, DATE_ADD(CURDATE(), INTERVAL 120 DAY));

-- Create realistic opening stock for every food item at every cinema.
-- CinemaFood is the cinema-specific inventory; Food.FoodQty is kept as the
-- aggregate stock total for compatibility with pages that read the Food table.
INSERT INTO CinemaFood (CinemaID, FoodID, FoodQty)
SELECT
  c.CinemaID,
  f.FoodID,
  CASE f.FoodType
    WHEN 'Beverages' THEN 65
    WHEN 'Snacks' THEN 45
    WHEN 'Main Course' THEN 28
    WHEN 'Combo' THEN 20
    WHEN 'Dessert' THEN 24
    ELSE 25
  END + MOD(c.CinemaID * 7 + f.FoodID * 3, 16)
FROM Cinema c
CROSS JOIN Food f;

-- Keep the legacy Food stock column equal to the sum of all cinema stocks.
UPDATE Food f
SET f.FoodQty = (
  SELECT COALESCE(SUM(cf.FoodQty), 0)
  FROM CinemaFood cf
  WHERE cf.FoodID = f.FoodID
);

-- =========================================================
-- 13. SEED DATA: REWARDS
-- =========================================================

INSERT INTO Reward
(RewardName, RewardType, PointsRequired, Stock, VoucherAmount, VoucherScope)
VALUES
('RM10 Food Voucher', 'voucher', 200, 40, 10.00, 'food'),
('Movie Poster Card', 'Collectibles', 150, 25, NULL, 'all'),
('RM10 Ticket Voucher', 'voucher', 400, 20, 10.00, 'tickets'),
('Free Popcorn', 'food', 250, 30, NULL, 'food'),
('RM5 Food Voucher', 'voucher', 120, 50, 5.00, 'food');

-- A sample unused voucher for the demo customer Daniel Lim.
-- His PointsBalance is already net of the 200 points spent to redeem it.
INSERT INTO Redemption (UserID, RewardID, PointsDeducted, RedeemDate, Status)
VALUES (3, 1, 200, CURDATE(), 'Available');
UPDATE Reward SET Stock = Stock - 1 WHERE RewardID = 1;

-- =========================================================
-- 14. SEED DATA: PROMOTIONS
-- Dates are relative so the promotions remain active after import.
-- =========================================================

INSERT INTO Promotion
(PromoCode, PromoName, DiscountType, DiscountValue, ValidFrom, ValidTo, Status)
VALUES
('CINEMA10', '10% Off Movie Tickets', 'percent', 10.00,
 DATE_SUB(CURDATE(), INTERVAL 30 DAY), DATE_ADD(CURDATE(), INTERVAL 365 DAY), 'Active'),
('FNB5', 'RM5 Off Food and Beverage', 'fixed', 5.00,
 DATE_SUB(CURDATE(), INTERVAL 30 DAY), DATE_ADD(CURDATE(), INTERVAL 365 DAY), 'Active'),
('WELCOME15', 'Welcome 15% Discount', 'percent', 15.00,
 DATE_SUB(CURDATE(), INTERVAL 30 DAY), DATE_ADD(CURDATE(), INTERVAL 180 DAY), 'Active'),
('MOVIE8', 'RM8 Ticket Discount', 'fixed', 8.00,
 DATE_SUB(CURDATE(), INTERVAL 7 DAY), DATE_ADD(CURDATE(), INTERVAL 90 DAY), 'Active');

-- =========================================================
-- 15. SAMPLE SALES: PAID BOOKINGS AND FOOD ORDERS
-- These records make the customer booking history and sales reports
-- meaningful on first launch. SeatHold is intentionally left empty
-- because seat holds are temporary and should be created during checkout.
-- =========================================================

-- Pick a valid upcoming showtime in each cinema for the sample bookings.
SET @showtime1 = (
  SELECT s.ShowtimeID FROM Showtime s
  JOIN Hall h ON h.HallID = s.HallID
  WHERE h.CinemaID = 1
  ORDER BY s.ShowDate, s.StartTime, s.ShowtimeID LIMIT 1
);
SET @showtime2 = (
  SELECT s.ShowtimeID FROM Showtime s
  JOIN Hall h ON h.HallID = s.HallID
  WHERE h.CinemaID = 2
  ORDER BY s.ShowDate, s.StartTime, s.ShowtimeID LIMIT 1
);
SET @showtime3 = (
  SELECT s.ShowtimeID FROM Showtime s
  JOIN Hall h ON h.HallID = s.HallID
  WHERE h.CinemaID = 3
  ORDER BY s.ShowDate, s.StartTime, s.ShowtimeID LIMIT 1
);
SET @price1 = (SELECT BasePrice FROM Showtime WHERE ShowtimeID = @showtime1);
SET @price2 = (SELECT BasePrice FROM Showtime WHERE ShowtimeID = @showtime2);
SET @price3 = (SELECT BasePrice FROM Showtime WHERE ShowtimeID = @showtime3);
SET @earn1 = FLOOR(@price1 * 2);
SET @earn2 = FLOOR(@price2 * 2);
SET @earn3 = FLOOR(@price3 * 2);

-- Booking 1: Sarah Tan buys two tickets at KLCC.
INSERT INTO `Order`
(UserID, CinemaID, PointsUsed, PointsEarned, PaymentMethod, PaymentStatus, PromoID, DiscountAmount, TotalAmount)
VALUES (2, 1, 0, @earn1, 'Credit card', 'Paid', NULL, 0.00, @price1 * 2);
SET @order1 = LAST_INSERT_ID();
INSERT INTO Ticket (SeatNumber, TicketType, OrderID, ShowtimeID, TicketPrice)
VALUES ('A1', 'Adult', @order1, @showtime1, @price1),
       ('A2', 'Adult', @order1, @showtime1, @price1);
UPDATE User SET PointsBalance = PointsBalance + @earn1, TotalPoints = TotalPoints + @earn1 WHERE UserID = 2;

-- Booking 2: Daniel Lim buys two tickets at LaLaport.
INSERT INTO `Order`
(UserID, CinemaID, PointsUsed, PointsEarned, PaymentMethod, PaymentStatus, PromoID, DiscountAmount, TotalAmount)
VALUES (3, 2, 0, @earn2, 'E-wallet', 'Paid', NULL, 0.00, @price2 * 2);
SET @order2 = LAST_INSERT_ID();
INSERT INTO Ticket (SeatNumber, TicketType, OrderID, ShowtimeID, TicketPrice)
VALUES ('A1', 'Adult', @order2, @showtime2, @price2),
       ('A2', 'Child', @order2, @showtime2, @price2);
UPDATE User SET PointsBalance = PointsBalance + @earn2, TotalPoints = TotalPoints + @earn2 WHERE UserID = 3;

-- Booking 3: Aisha Rahman buys two tickets at 1 Utama.
INSERT INTO `Order`
(UserID, CinemaID, PointsUsed, PointsEarned, PaymentMethod, PaymentStatus, PromoID, DiscountAmount, TotalAmount)
VALUES (4, 3, 0, @earn3, 'Debit card', 'Paid', NULL, 0.00, @price3 * 2);
SET @order3 = LAST_INSERT_ID();
INSERT INTO Ticket (SeatNumber, TicketType, OrderID, ShowtimeID, TicketPrice)
VALUES ('A1', 'Adult', @order3, @showtime3, @price3),
       ('A2', 'Adult', @order3, @showtime3, @price3);
UPDATE User SET PointsBalance = PointsBalance + @earn3, TotalPoints = TotalPoints + @earn3 WHERE UserID = 4;

-- Food order 4: Jason Wong buys popcorn and Coca-Cola at Pavilion.
INSERT INTO `Order`
(UserID, CinemaID, PointsUsed, PointsEarned, PaymentMethod, PaymentStatus, PromoID, DiscountAmount, TotalAmount)
VALUES (5, 4, 0, 36, 'E-wallet', 'Paid', NULL, 0.00, 36.00);
SET @order4 = LAST_INSERT_ID();
INSERT INTO FoodOrderDetail (OrderID, FoodID, FoodStock, PointsPaid, SubTotal)
VALUES (@order4, 1, 2, 0, 24.00),
       (@order4, 5, 2, 0, 12.00);
UPDATE CinemaFood SET FoodQty = FoodQty - 2 WHERE CinemaID = 4 AND FoodID IN (1, 5);
UPDATE Food SET FoodQty = FoodQty - 2 WHERE FoodID IN (1, 5);
UPDATE User SET PointsBalance = PointsBalance + 36, TotalPoints = TotalPoints + 36 WHERE UserID = 5;

-- Food order 5: Mei Chen buys one Combo Set A and two brownies at Mid Valley.
INSERT INTO `Order`
(UserID, CinemaID, PointsUsed, PointsEarned, PaymentMethod, PaymentStatus, PromoID, DiscountAmount, TotalAmount)
VALUES (6, 5, 0, 43, 'Credit card', 'Paid', NULL, 0.00, 43.00);
SET @order5 = LAST_INSERT_ID();
INSERT INTO FoodOrderDetail (OrderID, FoodID, FoodStock, PointsPaid, SubTotal)
VALUES (@order5, 12, 1, 0, 25.00),
       (@order5, 14, 2, 0, 18.00);
UPDATE CinemaFood SET FoodQty = FoodQty - 1 WHERE CinemaID = 5 AND FoodID = 12;
UPDATE CinemaFood SET FoodQty = FoodQty - 2 WHERE CinemaID = 5 AND FoodID = 14;
UPDATE Food SET FoodQty = FoodQty - 1 WHERE FoodID = 12;
UPDATE Food SET FoodQty = FoodQty - 2 WHERE FoodID = 14;
UPDATE User SET PointsBalance = PointsBalance + 43, TotalPoints = TotalPoints + 43 WHERE UserID = 6;

-- =========================================================
-- 16. QUICK DATA CHECK
-- =========================================================

SELECT COUNT(*) AS TotalCinemas FROM Cinema;
SELECT COUNT(*) AS TotalHalls FROM Hall;
SELECT COUNT(*) AS TotalSeats FROM Seat;
SELECT COUNT(*) AS TotalMovies FROM Movie;
SELECT COUNT(*) AS TotalShowtimes FROM Showtime;
SELECT COUNT(*) AS TotalFoodItems FROM Food;
SELECT COUNT(*) AS TotalCinemaFoodRows FROM CinemaFood;
SELECT COUNT(*) AS TotalUsers FROM User;
SELECT COUNT(*) AS TotalOrders FROM `Order`;
SELECT COUNT(*) AS TotalTickets FROM Ticket;
SELECT COUNT(*) AS TotalFoodOrderLines FROM FoodOrderDetail;
SELECT COUNT(*) AS TotalRedemptions FROM Redemption;
SELECT SUM(FoodQty) AS TotalCinemaInventoryUnits FROM CinemaFood;
