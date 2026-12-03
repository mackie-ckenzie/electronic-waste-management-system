import os
from docx import Document
from docx.shared import Inches, Pt
from PIL import Image

def get_text_from_file(filepath, lines_limit=100):
    try:
        with open(filepath, 'r', encoding='utf-8') as f:
            lines = f.readlines()
            if len(lines) > lines_limit:
                return "".join(lines[:lines_limit]) + "\n\n... (truncated for brevity) ..."
            return "".join(lines)
    except Exception as e:
        return f"Error reading {filepath}: {str(e)}"

# 1. Extract frames from WebP if Pillow supports it
webp_path = r"C:\Users\DAVIS\.gemini\antigravity\brain\021e7c81-a0ad-4089-8e87-dd86f646f157\run_ewms_app_1777276432321.webp"
screenshot_login = r"c:/xampp/htdocs/ewms/screenshot_login.png"
screenshot_dashboard = r"c:/xampp/htdocs/ewms/screenshot_dash.png"

try:
    img = Image.open(webp_path)
    img.seek(0) # First frame (Login/Homepage)
    img.save(screenshot_login)
    
    # Last frame (Dashboard)
    img.seek(img.n_frames - 1)
    img.save(screenshot_dashboard)
    print("Screenshots extracted successfully.")
except Exception as e:
    print(f"Error extracting screenshots: {e}")

# 2. Modify Document
doc_path = r"c:\xampp\htdocs\ewms\EWMS FINAL PROJECT.docx"
try:
    doc = Document(doc_path)
except Exception as e:
    print(f"Failed to open '{doc_path}'. Error: {e}")
    # Create new if it somehow fails
    doc = Document()
    doc.add_heading('EWMS FINAL PROJECT', 0)

doc.add_page_break()
doc.add_heading('1. System Screenshots', level=1)

# Add login screenshot
doc.add_paragraph('Figure 1: Authentication Interface')
if os.path.exists(screenshot_login):
    doc.add_picture(screenshot_login, width=Inches(6.0))
else:
    doc.add_paragraph('[Screenshot missing]')

# Add dashboard screenshot
doc.add_paragraph('Figure 2: Household User Dashboard')
if os.path.exists(screenshot_dashboard):
    doc.add_picture(screenshot_dashboard, width=Inches(6.0))
else:
    doc.add_paragraph('[Screenshot missing]')

doc.add_page_break()
doc.add_heading('2. Implementation Highlights', level=1)
doc.add_paragraph("The following core code structures were implemented to provide the backend functionality.")

files_to_include = [
    ('Database Connection & Configuration (includes/db_connection.php)', r"c:/xampp/htdocs/ewms/includes/db_connection.php", 60),
    ('Database Schema Snippet (database_schema.sql)', r"c:/xampp/htdocs/ewms/database_schema.sql", 100),
    ('Automated Seeding Logic (seed_database.php)', r"c:/xampp/htdocs/ewms/seed_database.php", 100),
    ('Household Dashboard Example (users/dashboard.php)', r"c:/xampp/htdocs/ewms/users/dashboard.php", 100),
]

for title, path, limit in files_to_include:
    doc.add_heading(title, level=2)
    code_content = get_text_from_file(path, limit)
    
    # Add as code block using basic paragraph styling (Courier New)
    p = doc.add_paragraph()
    run = p.add_run(code_content)
    run.font.name = 'Courier New'
    run.font.size = Pt(8)

# Save
output_path = r"c:\xampp\htdocs\ewms\EWMS FINAL PROJECT.docx"
doc.save(output_path)
print("Document updated and saved successfully!")
