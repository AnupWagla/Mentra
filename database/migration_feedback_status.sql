ALTER TABLE `feedback`
  MODIFY `status` ENUM('Submitted','Under Review','Revision Required','Approved','Rejected')
  DEFAULT 'Revision Required';
