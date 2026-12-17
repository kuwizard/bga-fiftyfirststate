CREATE TABLE IF NOT EXISTS `fixture`
(
    `name`  varchar(50) NOT NULL,
    `value` JSON,
    PRIMARY KEY (`name`)
) ENGINE = InnoDB;
