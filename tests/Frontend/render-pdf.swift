import AppKit
import PDFKit

let input = URL(fileURLWithPath: CommandLine.arguments[1])
let output = CommandLine.arguments[2]
guard let document = PDFDocument(url: input) else { fatalError("PDF unreadable") }
print("Pages: \(document.pageCount)")
for index in 0..<document.pageCount {
    guard let page = document.page(at: index) else { continue }
    let image = page.thumbnail(of: NSSize(width: 900, height: 1273), for: .mediaBox)
    guard let tiff = image.tiffRepresentation,
          let bitmap = NSBitmapImageRep(data: tiff),
          let png = bitmap.representation(using: .png, properties: [:]) else { continue }
    try png.write(to: URL(fileURLWithPath: "\(output)-\(index+1).png"))
}
