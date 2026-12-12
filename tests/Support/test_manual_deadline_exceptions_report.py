import sqlite3
import unittest
from pathlib import Path


class ManualDeadlineExceptionsReportTest(unittest.TestCase):
    def test_aggregate_partitions_and_missing_data_without_duplicate_attempts(self):
        db = sqlite3.connect(':memory:')
        db.executescript('''
            CREATE TABLE invoices (id INTEGER, pengajuan_id INTEGER, order_id INTEGER, status TEXT, bank_snapshot TEXT, due_at TEXT, manual_deadline_cohort BOOLEAN);
            CREATE TABLE pengajuan (id INTEGER, status TEXT);
            CREATE TABLE payments (request_id INTEGER);
            CREATE TABLE payment_proofs (order_id INTEGER);
            INSERT INTO pengajuan VALUES (1,'Menunggu Pembayaran'),(2,'Menunggu Pembayaran'),(3,'Menunggu Pembayaran'),(4,'Menunggu Pembayaran'),(5,'Lunas');
            INSERT INTO invoices VALUES
              (1,1,1,'issued','{}','2000-01-01 00:00:00',0),
              (2,2,2,'issued','{}','2999-01-01 00:00:00',0),
              (3,3,3,'issued','{}','2000-01-01 00:00:00',1),
              (4,4,NULL,'issued','{}',NULL,NULL),
              (5,5,5,'issued','{}','2000-01-01 00:00:00',0),
              (6,1,1,'draft','{}','2000-01-01 00:00:00',0),
              (7,1,1,'issued',NULL,'2000-01-01 00:00:00',0);
            INSERT INTO payments VALUES (2),(2),(3);
            INSERT INTO payment_proofs VALUES (2),(2);
        ''')
        sql = (Path(__file__).resolve().parents[2] / 'docs/manual-deadline-exceptions-report.sql').read_text(encoding='utf-8')
        rows = db.execute(sql).fetchall()
        self.assertEqual(rows, [('cohort_false_only', 1, 1, 0, 0, 0, 0), ('cohort_false_and_gateway', 1, 0, 1, 0, 0, 1), ('cohort_true_gateway', 1, 1, 0, 0, 0, 0), ('cohort_unknown', 1, 0, 0, 1, 1, 0)])


if __name__ == '__main__':
    unittest.main()
