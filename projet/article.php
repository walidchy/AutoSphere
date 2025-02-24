<!DOCTYPE html>
<html>
<head>
    <title>Article List</title>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="bootstrap.min.css">
    <style>
        a { color: black; 
            text-decoration: none; }
        h1 { text-decoration: underline;
         }
        .spinner-border { display: none;
         }
         * {
            margin: 0;
            padding: 0;
            font-family: Arial, sans-serif;
        }
        span, #l {
            color: blue;
        }        
        header {
            display: flex;
            background: black;
            justify-content: space-between;
            align-items: center;
            padding: 20px;
            color: white;
        }
        a {
            text-decoration: none;
            color: white;
        }
        ul {
            list-style: none;
            display: flex;
            gap: 2vw;
        }
        header ul li {
            position: relative;
        }
        header ul li::after {
            content: '';
            position: absolute;
            width: 0%;
            height: 2px;
            background-color: white;
            left: 0;
            bottom: -5px;
            transition: 0.3s;
        }
        header ul li:hover::after {
            width: 100%;
        }
    </style>
</head>
<header>
        <h2><span>My Car</span> Store</h2>
        <nav>
            <ul>
                <li><a href="index.html" id="l">Accueil</a></li>
                <li><a href="client.php">Clients</a></li>
                <li><a href="command.php">Commands</a></li>
                <li><a href="details.php">Details</a></li>
                <li><a href="article.php">Cars</a></li>
                <li><a href="contact.html">Contact</a></li>
            </ul>
        </nav>
    </header>
<body>
    <h1>List of Articles:</h1>
    <input type="text" id="searchBar" class="form-control" placeholder="Search for articles..." onkeyup="filterTable()">
    <button class="btn btn-secondary my-3" onclick="exportTableToCSV('articles.csv')">Export to CSV</button>
    <div class="spinner-border text-primary" role="status" id="spinner">
        <span class="sr-only">Loading...</span>
    </div>
    <table border="1" class="table table-hover" id="articleTable">
        <thead>
            <tr>
                <th>Article ID</th>
                <th>Article Name</th>
                <th>Description</th>
                <th>Price</th>
                <th>Quantity</th>
                <th>Options</th>
            </tr>
        </thead>
        <tbody>
            <?php
            require "connecter.php";
            $req = "SELECT * FROM article";
            $res = $con->query($req);
            foreach ($res->fetchAll() as $v) { ?>
            <tr>
                <td><?php echo $v["article_id"] ?></td>
                <td><?php echo $v["article_name"] ?></td>
                <td><?php echo $v["article_description"] ?></td>
                <td><?php echo $v["article_price"] ?></td>
                <td><?php echo $v["article_quantity"] ?></td>
                <td>
                    <button class="btn btn-danger" data-bs-toggle="tooltip" data-bs-placement="top" title="Delete Article"><a href="supp_article.php?article_id=<?php echo $v["article_id"] ?>">Delete</a></button>
                    <button class="btn btn-success" data-bs-toggle="tooltip" data-bs-placement="top" title="Edit Article"><a href="modif_article.php?article_id=<?php echo $v["article_id"] ?>">Edit</a></button>
                </td>
            </tr>
            <?php } ?>
        </tbody>
    </table>
    <input type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addArticleModal" value="Add New Article">
    <div class="modal fade" id="addArticleModal" tabindex="-1" aria-labelledby="articleModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="articleModalLabel">New Article</h5>
                    <button type="button" class="close" data-bs-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <form method="post" action="ajoutarticle.php">
                        <div class="form-group">
                            <label for="article_id" class="form-label">Article ID</label>
                            <input type="text" class="form-control" id="article_id" name="article_id" required>
                            <label for="articleName" class="form-label">Article Name</label>
                            <input type="text" class="form-control" id="articleName" name="article_name" required>
                            <label for="description" class="form-label">Description</label>
                            <textarea class="form-control" id="description" name="article_description" required></textarea>
                            <label for="price" class="form-label">Price</label>
                            <input type="number" class="form-control" id="price" name="article_price" required>
                            <label for="quantity" class="form-label">Quantity</label>
                            <input type="number" class="form-control" id="quantity" name="article_quantity" required>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                            <button type="submit" class="btn btn-primary" name="btnArticle">Save Article</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
    <script src="bootstrap.bundle.min.js"></script>
    <script src="main.js"></script>
    <script>
        function filterTable() {
            let input = document.getElementById('searchBar');
            let filter = input.value.toUpperCase();
            let table = document.getElementById('articleTable');
            let tr = table.getElementsByTagName('tr');
            for (let i = 1; i < tr.length; i++) {
                let td = tr[i].getElementsByTagName('td');
                let showRow = false;
                for (let j = 0; j < td.length - 1; j++) {
                    if (td[j].innerText.toUpperCase().indexOf(filter) > -1) {
                        showRow = true;
                        break;
                    }
                }
                tr[i].style.display = showRow ? '' : 'none';
            }
        }

        function exportTableToCSV(filename) {
            let csv = [];
            let rows = document.querySelectorAll("table tr");

            for (let i = 0; i < rows.length; i++) {
                let row = [], cols = rows[i].querySelectorAll("td, th");
                
                for (let j = 0; j < cols.length; j++) 
                    row.push(cols[j].innerText);

                csv.push(row.join(","));        
            }

            downloadCSV(csv.join("\n"), filename);
        }

        function downloadCSV(csv, filename) {
            let csvFile;
            let downloadLink;

            csvFile = new Blob([csv], {type: "text/csv"});

            downloadLink = document.createElement("a");

            downloadLink.download = filename;

            downloadLink.href = window.URL.createObjectURL(csvFile);

            downloadLink.style.display = "none";

            document.body.appendChild(downloadLink);

            downloadLink.click();
        }

        function showSpinner() {
            document.getElementById('spinner').style.display = 'block';
        }

        function hideSpinner() {
            document.getElementById('spinner').style.display = 'none';
        }

        document.addEventListener('DOMContentLoaded', function() {
            showSpinner();
            setTimeout(hideSpinner, 1000); 
        });

        var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'))
        var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
            return new bootstrap.Tooltip(tooltipTriggerEl)
        })
    </script>
</body>
</html>
