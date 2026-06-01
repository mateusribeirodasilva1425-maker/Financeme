import sqlite3
import random
from datetime import datetime, timedelta

def seed_db():
    conn = sqlite3.connect('finance.db')
    cursor = conn.cursor()

    # Limpar dados existentes
    cursor.execute("DELETE FROM transactions")
    cursor.execute("DELETE FROM subcategories")
    cursor.execute("DELETE FROM categories")
    cursor.execute("DELETE FROM cards")
    cursor.execute("DELETE FROM institutions")
    
    # Garantir que existe o usuário 1
    cursor.execute("INSERT OR IGNORE INTO users (id, username, password, email) VALUES (1, 'admin', 'admin', 'admin@admin.com')")

    # 1. Instituições
    institutions = [('Nubank',), ('Itaú',), ('Inter',), ('Bradesco',), ('Carteira (Dinheiro)',)]
    cursor.executemany("INSERT INTO institutions (name) VALUES (?)", institutions)
    inst_ids = [row[0] for row in cursor.execute("SELECT id FROM institutions").fetchall()]

    # 2. Cartões
    cards = [
        ('Nubank Principal', inst_ids[0], 5000.0, 10, 17),
        ('Itaú Personnalité', inst_ids[1], 15000.0, 15, 22),
        ('Inter Gold', inst_ids[2], 3000.0, 5, 12)
    ]
    cursor.executemany("INSERT INTO cards (name, institution_id, limit_value, closing_day, due_day) VALUES (?, ?, ?, ?, ?)", cards)
    card_ids = [row[0] for row in cursor.execute("SELECT id FROM cards").fetchall()]

    # 3. Categorias e Subcategorias
    categories_data = [
        ('Alimentação', 'despesa', [
            'Supermercado', 'Restaurante', 'Lanches/Ifood', 'Padaria'
        ]),
        ('Transporte', 'despesa', [
            'Combustível', 'Uber/99', 'Manutenção Carro', 'Estacionamento'
        ]),
        ('Moradia', 'despesa', [
            'Aluguel', 'Energia', 'Água', 'Internet', 'Condomínio'
        ]),
        ('Lazer', 'despesa', [
            'Cinema', 'Viagens', 'Assinaturas (Netflix/Spotify)', 'Hobbies'
        ]),
        ('Saúde', 'despesa', [
            'Farmácia', 'Consulta Médica', 'Academia'
        ]),
        ('Renda', 'receita', [
            'Salário', 'Freelance', 'Investimentos', 'Vendas'
        ])
    ]

    for cat_name, cat_type, subcats in categories_data:
        cursor.execute("INSERT INTO categories (name, type) VALUES (?, ?)", (cat_name, cat_type))
        cat_id = cursor.lastrowid
        for sub_name in subcats:
            cursor.execute("INSERT INTO subcategories (category_id, name) VALUES (?, ?)", (cat_id, sub_name))

    # Obter dados para transações
    # Mapeamento de subcategoria para sua categoria e tipo
    subcat_info = cursor.execute("""
        SELECT s.id, c.id, c.type FROM subcategories s 
        JOIN categories c ON s.category_id = c.id
    """).fetchall()
    
    subcats_despesa = [s for s in subcat_info if s[2] == 'despesa']
    subcats_receita = [s for s in subcat_info if s[2] == 'receita']

    # 4. Transações (Lançamentos)
    descriptions_despesa = [
        "Compra no Supermercado BH", "Jantar no Outback", "Abastecimento Posto Shell", 
        "Assinatura Netflix", "Farmácia Droga Raia", "Academia Smart Fit", 
        "Uber para o trabalho", "Aluguel Mensal", "Conta de Luz CEMIG",
        "Ifood de Sábado", "Manutenção do Carro", "Compra na Amazon",
        "Cinema com amigos", "Padaria da Esquina"
    ]
    descriptions_receita = ["Salário Mensal", "Projeto Freelance Website", "Rendimento Poupança", "Venda de Notebook"]

    now = datetime.now()
    transactions = []

    # Receitas fixas mensais (últimos 4 meses)
    for m in range(0, 4):
        date_obj = (now - timedelta(days=30*m)).replace(day=5)
        date_str = date_obj.strftime('%Y-%m-%d')
        transactions.append((
            1, 'receita', 5500.0, date_str, date_str, 
            subcats_receita[0][1], subcats_receita[0][0], random.choice(inst_ids), 
            None, descriptions_receita[0], 'Concluído'
        ))

    # Despesas aleatórias (50 lançamentos)
    for _ in range(50):
        days_ago = random.randint(0, 90)
        date_obj = now - timedelta(days=days_ago)
        date_str = date_obj.strftime('%Y-%m-%d')
        
        status = 'Pendente' if days_ago < 5 and random.random() < 0.5 else 'Concluído'
        card_id = random.choice(card_ids) if random.random() < 0.6 else None
        sub = random.choice(subcats_despesa)
        
        transactions.append((
            1, 'despesa', round(random.uniform(15.0, 650.0), 2), date_str, date_str,
            sub[1], sub[0], random.choice(inst_ids), 
            card_id, random.choice(descriptions_despesa), status
        ))

    cursor.executemany("""
        INSERT INTO transactions 
        (user_id, type, amount, event_date, effective_date, category_id, subcategory_id, institution_id, card_id, description, status) 
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    """, transactions)

    conn.commit()
    conn.close()
    print("Banco de dados populado com sucesso!")

if __name__ == "__main__":
    seed_db()
