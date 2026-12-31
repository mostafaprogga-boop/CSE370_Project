-- Run once before using admin_loan_monitor.php or account restrictions.
ALTER TABLE Loan
    ADD COLUMN is_void TINYINT(1) NOT NULL DEFAULT 0;

ALTER TABLE Loan
    MODIFY COLUMN loanID INT(11) NOT NULL AUTO_INCREMENT;

ALTER TABLE End_User
    ADD COLUMN is_restricted TINYINT(1) NOT NULL DEFAULT 0;
