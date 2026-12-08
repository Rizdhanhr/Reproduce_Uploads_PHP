<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <title>Test Upload</title>
</head>

<body>
    <h3>Test Upload File (uploads/index.php)</h3>
    <form action="uploads/index.php" method="post" enctype="multipart/form-data">
        <input type="file" name="files[]" multiple required>
        <button type="submit">Upload</button>
    </form>
</body>

</html>