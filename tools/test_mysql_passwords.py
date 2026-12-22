import pymysql
import sys

# Try standard mysql connection via socket/TCP
passwords = [
    '', 'root', 'admin', 'password', '123456', '12345678', '123456789',
    'lenovo', 'Lenovo', 'Lenovo@123', 'lenovo123',
    'Root@123', 'Root1234', 'Admin@123', 'admin123', 'Admin1234',
    'mysql', 'mysql123', 'Mysql@123',
    'bagde', 'Bagde', 'Bagde@123', 'BagdeERP', 'BagdeERP@123', 'ranjeet', 'Ranjeet@123',
    'system', 'manager', 'toor'
]

users = ['root', 'bagde', 'admin', 'bagde_erp', 'bagdeerp']

for u in users:
    for p in passwords:
        try:
            conn = pymysql.connect(host='127.0.0.1', user=u, password=p, port=3306, connect_timeout=1)
            print(f"SUCCESS! Connected with user='{u}', password='{p}'")
            with conn.cursor() as cur:
                cur.execute("SHOW DATABASES")
                print("Databases:", [row[0] for row in cur.fetchall()])
            conn.close()
            sys.exit(0)
        except Exception as e:
            pass

print("No password matched.")
