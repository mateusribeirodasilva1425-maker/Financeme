import sqlite3
import os

db_path = '/home/ubuntu/financeME/financeME_tela_cheia_final/financeME/finance.db'

if not os.path.exists(db_path):
    print(f"Banco de dados não encontrado em {db_path}")
    exit(1)

conn = sqlite3.connect(db_path)
cursor = conn.cursor()

try:
    # 1. Verificar se a coluna subcategory_id já existe
    cursor.execute("PRAGMA table_info(budgets)")
    cols = cursor.fetchall()
    has_subcat = any(col[1] == 'subcategory_id' for col in cols)

    if not has_subcat:
        print("Adicionando coluna subcategory_id à tabela budgets...")
        cursor.execute("ALTER TABLE budgets ADD COLUMN subcategory_id INTEGER REFERENCES subcategories(id) ON DELETE CASCADE")
        conn.commit()
        print("Coluna adicionada com sucesso.")
    else:
        print("Coluna subcategory_id já existe.")

    print("Migração concluída com sucesso.")
except Exception as e:
    print(f"Erro na migração: {e}")
finally:
    conn.close()
