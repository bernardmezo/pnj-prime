import sqlite3
import unittest
from pathlib import Path


class GatewayExclusionReportTest(unittest.TestCase):
    def test_counts_invoices_not_attempts_and_excludes_other_cases(self):
        db = sqlite3.connect(':memory:')
        db.executescript('''
            CREATE TABLE invoices (id INTEGER, pengajuan_id INTEGER, order_id INTEGER, status TEXT, bank_snapshot TEXT, due_at TEXT, manual_deadline_cohort BOOLEAN);
            CREATE TABLE pengajuan (id INTEGER, status TEXT);
            CREATE TABLE payments (request_id INTEGER, status TEXT);
            INSERT INTO pengajuan VALUES (1,'Menunggu Pembayaran'),(2,'Menunggu Pembayaran'),(3,'Lunas'),(4,'Menunggu Pembayaran');
            INSERT INTO invoices VALUES
              (1,1,1,'issued','{}','2000-01-01 00:00:00',1),
              (2,2,2,'issued','{}','2999-01-01 00:00:00',1),
              (3,3,3,'issued','{}','2000-01-01 00:00:00',1),
              (4,4,4,'issued','{}','2000-01-01 00:00:00',0),
              (5,4,4,'issued','{}','2000-01-01 00:00:00',1),
              (6,1,NULL,'issued','{}','2000-01-01 00:00:00',1),
              (7,1,1,'draft','{}','2000-01-01 00:00:00',1);
            INSERT INTO payments VALUES (1,'failed'),(1,'pending'),(2,'settled'),(3,'pending');
        ''')
        sql = (Path(__file__).resolve().parents[2] / 'docs/manual-deadline-gateway-exclusions.sql').read_text(encoding='utf-8')
        self.assertEqual([(2, 1, 1)], db.execute(sql).fetchall())


if __name__ == '__main__':
    unittest.main()
