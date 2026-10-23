# Kiến trúc chất lượng RAG cho Learning Object

## Mục tiêu

Thay đổi này xử lý nguyên nhân khiến học liệu thiếu độ phủ và đoạn nguồn bị cắt khó hiểu. Đây là technical backlog về chất lượng/reliability của RAG, không tự tạo Product Backlog ID hoặc tuyên bố một User Story mới đã hoàn thành.

Hệ thống có hai nhu cầu khác nhau và không dùng chung một chiến lược một cách máy móc:

- **Theo chủ đề:** Quiz, Flashcard, Slide và Mindmap tập trung cần phản hồi nhanh từ các đoạn liên quan nhất.
- **Toàn tài liệu:** Quiz, Flashcard, Mindmap và Slide phải được biên soạn từ đề cương có dẫn chứng của toàn bộ tài liệu được chọn, không thể chỉ lấy Top-K đoạn gần nhất.

## Ingestion có cấu trúc

`ai-service/rag_pipeline.py` tạo chunk theo câu, không cắt giữa câu nếu có thể, với cửa sổ mặc định khoảng 420 từ và overlap 60 từ. Chunk mới giữ thêm:

- vị trí bắt đầu/kết thúc và khoảng trang;
- tiêu đề mục, đường dẫn heading;
- tên chiến lược chunking và content hash.

Metadata được lưu cả ở MySQL `document_chunks` và ChromaDB. Migration `000030` chỉ thêm cột nullable nên chunk/vector cũ vẫn đọc được. Tài liệu cũ chỉ nhận metadata mới khi người dùng chủ động xử lý lại; migration không tự re-embed và không xóa dữ liệu.

## Topic RAG

`search_collection()` lấy một tập ứng viên semantic lớn hơn, đa dạng hóa theo section/locator, rồi mở rộng chunk liền trước/liền sau. Mục tiêu là tránh đưa một câu nằm sát biên chunk cho Gemini mà thiếu phần giải thích kế cận.

Preview nguồn cắt tại ranh giới từ và thêm dấu `…`, không cắt cứng giữa chữ. Điểm similarity vẫn chỉ là chỉ báo tương đối, không phải xác suất đúng.

## Whole-document Learning Objects

Lecturer chọn **Toàn tài liệu** và phải chỉ định ít nhất một tài liệu đã xử lý. FastAPI:

1. đọc toàn bộ active chunks của các tài liệu theo thứ tự document/chunk;
2. chia thành các batch theo ngân sách ký tự;
3. tạo mini-outline có citation cho từng batch (map);
4. dùng đề cương có dẫn chứng làm nền cho Quiz, Flashcard, Mindmap hoặc Slide;
5. kiểm tra độ phủ, trùng lặp và cấu trúc trước khi chấp nhận kết quả; kết quả yếu được yêu cầu sửa một lần;
6. server ánh xạ citation index về vector ID và source locator thật.

Mindmap không bị ép phải có đúng `target_node_count`. Giá trị này chỉ định hướng ngân sách chi tiết. Quality gate đánh giá số nút tương đối với lượng evidence, độ sâu thực tế, số nhánh có nội dung con và nhãn trùng lặp. Một cây ít nút vẫn hợp lệ khi nguồn thật sự ít; một cây chỉ liệt kê tên chương sẽ bị từ chối khi outline cho thấy còn nhiều chủ đề con.

Quiz, Flashcard và Slide vẫn giữ đúng số item do Lecturer yêu cầu vì đây là contract trình bày, nhưng quality gate còn yêu cầu các item khác nhau và phân bố citation qua nhiều phần nguồn khi chế độ toàn tài liệu có đủ evidence.

Từng kết quả map được cache trong SQLite theo model, prompt version và nội dung đầu vào. File cache nằm trong Docker volume `ai_cache`. Nếu quota/provider lỗi sau một số batch, lần retry dùng lại batch đã thành công và chỉ gọi phần còn thiếu. Cache này không thay thế MySQL/ChromaDB và không chứa API key.

## Đánh đổi và giới hạn trung thực

- Whole-document cần nhiều lần gọi generation hơn Topic RAG, nên lâu và tốn token hơn; tác vụ chạy qua queue nền với timeout 30 phút.
- Cache phụ thuộc chính xác model/prompt/input. Thay model, prompt version hoặc reprocess tài liệu sẽ tạo fingerprint mới thay vì tái sử dụng kết quả cũ không an toàn.
- Heading detection là best-effort với PDF/DOC/DOCX đã trích xuất text; tài liệu scan ảnh chưa OCR vẫn không có nội dung tốt.
- Dữ liệu cũ tương thích nhưng chưa có heading/page span phong phú cho tới khi reprocess.
- Chế độ toàn tài liệu dùng nhiều provider call và có thể chạm quota sớm hơn; cache theo batch giúp retry không lặp phần đã hoàn tất nhưng không biến giới hạn provider thành vô hạn.
- Không có thay đổi nào reset MySQL, ChromaDB hoặc các volume đang có.

## Contract chính

Mọi Learning Object generation và source preview nhận:

- `scope_mode`: `topic` hoặc `whole_document`;

Mindmap nhận thêm:

- `target_node_count`: 10–120, chỉ là mục tiêu chi tiết, không ép mô hình bịa thêm nút;
- `depth`: 2–5.

Với `whole_document`, `document_ids` không được rỗng. Source preview cùng mode đọc đại diện trải đều trên toàn phạm vi mà không gọi generation model.

## Bằng chứng kiểm tra ngày 22/10/2026

- Docker production build của `ai` và `web` thành công; Vite xử lý 116 modules.
- Pytest: **48 passed** (còn một deprecation warning từ Starlette dependency).
- PHPUnit: **66 tests / 487 assertions**, tất cả pass.
- Browser E2E trên Course 8 / Document 11 xác nhận chế độ toàn tài liệu đọc phạm vi **926 chunks**, hiển thị 10 đoạn đại diện và không có console error/warning.
- Tám service Compose đang chạy; migration `000030` đã ở trạng thái `Ran`.
- ChromaDB sau thay đổi vẫn có **1.736 active vectors** và **0 staging vector**; không volume nào bị reset.
- Không gọi Gemini generation thật trong đợt kiểm tra này. Vì vậy chất lượng nội dung Mindmap toàn tài liệu với provider thật vẫn cần một lần nghiệm thu có chủ đích về thời gian, quota, grounding và cấu trúc trước khi coi là production-validated.

### Sửa lỗi vòng đời Gemini client ngày 23/10/2026

Lần chạy whole-document đầu tiên trên Course 8 thất bại ngay ở `map-1` với lỗi SDK `Cannot send a request, as the client has been closed`. Nguyên nhân là hàm cache phân cấp truy cập `.models` trên một `genai.Client` tạm thời, khác với các đường topic vốn giữ client trong biến cục bộ. Hàm dùng chung hiện giữ client sống trong toàn bộ lời gọi SDK; regression test mô phỏng client nhạy với vòng đời đã được bổ sung. Hai generation run thất bại lịch sử vẫn được giữ nguyên để audit, không bị sửa hoặc xóa.

## Quality gate và bằng chứng ngày 23/10/2026

Sau khi một Mindmap thật chỉ trả về root và ba tên chương mặc dù yêu cầu độ sâu 5, pipeline được bổ sung quality gate thích ứng thay vì ép đúng `target_node_count`. Hệ thống đo số nút, độ sâu thực, số nhánh có chủ đề con và nhãn trùng lặp; khi evidence còn đủ mà cây quá nông, FastAPI yêu cầu model sửa một lần từ outline có dẫn chứng. Nếu bản sửa vẫn không đủ chất lượng, tác vụ thất bại rõ ràng thay vì lưu một Mindmap hình thức.

Cùng outline toàn tài liệu hiện được dùng cho cả Quiz, Flashcard, Mindmap và Slide. Quiz/Flashcard/Slide giữ đúng số item mà giao diện yêu cầu, đồng thời kiểm tra nội dung trùng và mức phân bố citation. Topic mode vẫn dùng structured retrieval có mở rộng lân cận; prompt và validation yêu cầu các item/nhánh kiến thức khác nhau, còn Mindmap topic cũng đi qua quality gate thích ứng.

Prompt version của hierarchical cache được tăng sau thay đổi này. Vì vậy kết quả map/reduce nông đã cache trước đây không được coi là đầu vào hợp lệ cho pipeline mới; volume cache không bị xóa và MySQL/ChromaDB không bị reset.

Bằng chứng tự động hiện tại:

- Pytest: **51 passed** (một deprecation warning từ Starlette dependency).
- PHPUnit: **66 tests / 494 assertions**.
- Frontend Vite production build: **116 modules**, thành công.
- Cả 8 Compose services đang chạy; `api`, `ai`, `mysql`, `chroma` và `mailpit` báo `healthy`.
- Không gọi Gemini thật và không tạo Learning Object mới trong đợt xác minh này. Provider E2E vẫn cần được nghiệm thu riêng bằng một tài liệu đã chọn, đồng thời quan sát thời gian, quota, cấu trúc và citation.

## Chống poisoned cache và citation ngoài phạm vi

Sự cố thực tế của Learning Object 32 cho thấy JSON schema không đủ để chứng minh grounding. Một map batch có 55 nguồn vẫn có thể nhận JSON hợp lệ về kiểu dữ liệu nhưng chứa `citation_indexes: [84]`. Trước thay đổi này, payload được ghi cache ngay sau Pydantic validation rồi mới bị bước ánh xạ nguồn từ chối. Retry vì vậy đọc lại cùng draft sai và thất bại tức thì.

Cache contract mới gồm cả hai tầng:

1. Pydantic xác minh hình dạng JSON và giới hạn trường.
2. Semantic validator duyệt mọi item/nút lồng nhau và yêu cầu citation nằm trong chính xác phạm vi nguồn của lời gọi hiện tại.

Chỉ payload qua cả hai tầng mới được ghi vào SQLite cache. Khi đọc phải entry lịch sử không hợp lệ, hệ thống xóa đúng cache key đó, giữ nguyên các batch hợp lệ khác và tạo lại phần thiếu. Nếu provider vừa trả citation sai, hệ thống không cache draft đó và cho phép đúng một lần tái sinh với chỉ dẫn phạm vi `1..N`; kết quả lần hai vẫn sai sẽ bị từ chối. Không có thao tác clamp, modulo hoặc tự đổi citation vì các cách đó sẽ tạo dẫn chứng giả.

Cơ chế kiểm tra/tái sinh được dùng cho output hierarchical của cả Quiz, Flashcard, Mindmap và Slide. Topic mode không dùng cache nhưng vẫn có cùng bounded grounding regeneration. Whole-document mode báo thêm metadata số batch phải sửa citation để phục vụ quan sát vận hành.

Laravel giữ lại category an toàn `GROUNDING_VALIDATION_FAILED` hoặc `QUALITY_INSUFFICIENT` trong generation run và hiển thị thông báo có thể hành động, nhưng không trả prompt, source text hoặc provider payload ra trình duyệt.

Bằng chứng regression sau sửa lỗi: Pytest **54 passed**; PHPUnit **67 tests / 498 assertions**. Chưa gọi provider thật hoặc tự tạo version mới trong bước kiểm tra này.

## Mindmap path contract và provider E2E ngày 23/10/2026

Generation run 54 (`Tổng Quan 3`, Course 8 / Document 11) cho thấy recursive JSON schema cũ vẫn có thể hợp lệ về kiểu dữ liệu nhưng model điền mọi `children` bằng mảng rỗng. Cả reduce và quality-repair chỉ còn 5 nút/2 tầng nên quality gate từ chối đúng với mã `QUALITY_INSUFFICIENT`.

Mindmap generation hiện dùng contract không đệ quy ở ranh giới provider: mỗi item trả một đường dẫn đầy đủ như `["Chương II", "Phép biện chứng", "Quy luật lượng–chất"]` cùng citation indexes. FastAPI tự ghép prefix thành cây, gộp citation, hấp thụ wrapper tên môn học bị lặp và gán ID ổn định. Cây nội bộ vẫn là payload `root/children` tương thích ngược với Laravel và Vue. Kiểm tra nhãn trùng chỉ áp dụng giữa các node cùng parent; cùng nhãn như “Khái niệm” ở hai chương khác nhau là hợp lệ.

Provider schema không đặt `maxItems=120` trên mảng lồng nhau vì Gemini có thể trả HTTP 400 khi constrained-decoding grammar quá phức tạp. FastAPI vẫn thực thi giới hạn 120 path sau khi parse; repair prompt dùng guardrail mềm theo `target_node_count`, không ép đúng số nút. Kết quả repair không qua semantic quality validation không được ghi cache.

Generation call có tối đa ba lần thử ngắn cho lỗi provider 503/high demand (`3s`, `6s` mặc định). Rate limit 429 vẫn được phân loại riêng; batch đã hoàn tất được giữ trong SQLite cache để lần retry tiếp tục phần thiếu. Không có vòng chờ vô hạn.

Provider E2E có chủ đích trên 926 active chunks của Document 11 đã trả HTTP 200 với **59 nodes**, **4 levels**, **9 root branches** và cả 9 nhánh đều có nội dung con. Pipeline dùng 18/18 map batch từ cache và một reduce cache hợp lệ; lần xác minh cuối mất 0,4 giây. Lần gọi trực tiếp này không tạo Learning Object/version trong MySQL và không thay đổi ChromaDB.

Bằng chứng regression sau thay đổi: Pytest **57 passed** (một warning dependency), PHPUnit **67 tests / 498 assertions**, Docker build `ai`, `api`, `generation-worker`, `web` thành công và tám Compose services đều running (`api`, `ai`, `mysql`, `chroma`, `mailpit` healthy).

## Mục lục chuẩn hóa và trình xem Mindmap — 23/10/2026

Vấn đề còn lại của sơ đồ 59 nút không nằm ở số lượng node mà ở hai tầng kiến trúc: pipeline cũ chỉ suy luận cấu trúc từ từng batch, còn SVG cũ tự co toàn bộ cây vào một viewport cố định. Khi tài liệu có nhiều chương, các nhánh cấp một dễ bị phẳng và chữ bị thu nhỏ đến mức không đọc được.

Pipeline ingestion mới tạo một **document outline chuẩn hóa** trước khi chunk:

1. ưu tiên bookmark/outline gốc của PDF;
2. với DOCX, ưu tiên style `Heading 1..6`;
3. nếu không có cấu trúc native, suy luận các heading đánh số, `Chương/Phần/Bài` và dòng tiêu đề nổi bật;
4. nếu tài liệu không có dấu hiệu cấu trúc đáng tin cậy, vẫn dùng đường fallback hiện hữu và ghi rõ nguồn cấu trúc là suy luận.

Migration tăng dần `000031` tạo `document_sections` và khóa ngoại nullable `document_chunks.document_section_id`. Section lưu parent, level, thứ tự, locator/page span, nguồn phát hiện và confidence. Chunk/vector mới lưu thêm `section_key` và `heading_path`; Laravel liên kết chunk với section trong cùng transaction sau khi FastAPI xử lý thành công. Dữ liệu cũ không bị backfill giả và không bị tự re-embed: cột liên kết giữ `NULL` cho tới khi Lecturer chủ động xử lý lại tài liệu.

Generation dùng outline đã persist làm xương sống. Whole-document chia batch theo ranh giới section, giữ thứ tự mục lục và quality gate kiểm tra độ phủ các nhánh chương chuẩn. Topic mode đưa các heading path liên quan vào context để kết quả tập trung vẫn nằm đúng vị trí trong cấu trúc giáo trình. Khi tài liệu cũ chưa có outline, pipeline tiếp tục dùng `provider_inferred` để tương thích ngược; không trình bày fallback này như mục lục gốc.

`MindmapViewer.vue` dùng kích thước node cố định thay vì auto-fit toàn cây. Lúc mở chỉ hiện root và các nhánh chương; người dùng mở/đóng từng nhánh, tập trung một nhánh, tìm node, kéo canvas, zoom quanh con trỏ và dùng chế độ toàn màn hình. Vì vậy sơ đồ lớn không còn bị thu nhỏ chỉ để mọi node cùng xuất hiện trong một khung 620 px.

Giới hạn trung thực:

- PDF scan ảnh vẫn cần OCR trước khi có thể suy luận mục lục tốt.
- Bookmark hoặc Heading style sai trong file nguồn có thể tạo outline sai; `detection_source` và `confidence` được lưu để có thể bổ sung UI hiệu chỉnh sau này.
- Tài liệu đã xử lý trước migration vẫn dùng bình thường nhưng chỉ nhận cấu trúc chuẩn sau một lần reprocess có chủ đích; thao tác này tiêu thụ embedding quota.
- Learning Object/Mindmap đã tạo trước đây không tự thay đổi. Cần tạo version mới sau khi reprocess để tận dụng outline chuẩn.

Bằng chứng tự động của checkpoint này: Pytest **61 passed**, PHPUnit **67 tests / 501 assertions**, migration `000031` đã chạy tăng dần, Vite production build thành công và tám Compose service chạy. Browser E2E với Mindmap 75 node xác nhận progressive disclosure, mở toàn bộ, tìm kiếm và zoom giữ kích thước chữ có thể đọc. Không gọi Gemini và không reprocess tài liệu trong đợt xác minh này.
